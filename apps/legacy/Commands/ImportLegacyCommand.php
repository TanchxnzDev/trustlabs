<?php

declare(strict_types=1);

namespace Apps\legacy\Commands;

use Apps\legacy\Importer;
use Apps\legacy\PgDump;
use Core\Console\Command;
use Core\Db\DB;

/**
 * php manage.php import_legacy D:\tr_backup\trustlab_db_20261201.sql --media=D:\tr_backup\media --replace
 *
 * Imports the old PostgreSQL data into the current MySQL database (ids kept), copies media
 * and prints a verification report (also saved in storage/logs/).
 */
final class ImportLegacyCommand extends Command
{
    public string $name = 'import_legacy';
    public string $help = 'Import old PostgreSQL .sql dump: import_legacy <dump.sql> [--media=<dir>] [--replace]';

    public function handle(array $args, array $options): int
    {
        $file = $args[0] ?? null;
        if ($file === null) {
            $this->error('Usage: import_legacy <dump.sql> [--media=<dir>] [--replace]');
            return 1;
        }
        $dump = new PgDump($file);
        $media = is_string($options['media'] ?? null) ? $options['media'] : null;
        $importer = new Importer(DB::connection(), $dump, $media, (string) settings('MEDIA_ROOT'));

        $this->line('Target database: ' . DB::connection()->databaseName());
        if ($importer->targetHasData()) {
            if (!isset($options['replace'])) {
                $this->error('The target database already has data. Run again with --replace to delete it and import.');
                return 1;
            }
            $importer->wipe();
        }

        $started = microtime(true);
        $importer->run();
        $report = $this->report($importer, $file, $media, microtime(true) - $started);
        $this->line($report);

        $logFile = base_path('storage/logs/import-' . now()->format('Ymd-His') . '.txt');
        file_put_contents($logFile, $report);
        $this->line("Report saved: {$logFile}");

        if ($importer->problems !== []) {
            $this->error(count($importer->problems) . ' problem(s) found, see report.');
            return 2;
        }
        $this->success('Import finished; counts and money totals match.');
        return 0;
    }

    private function report(Importer $imp, string $file, ?string $media, float $seconds): string
    {
        $lines = [
            'TRUST LAB legacy import report',
            'Dump: ' . $file,
            'Media: ' . ($media ?? '(not copied)'),
            'Database: ' . DB::connection()->databaseName(),
            'Time: ' . now()->format('Y-m-d H:i:s') . ' UTC (' . round($seconds, 1) . 's)',
            '',
            sprintf('%-44s %12s %12s  %s', 'Table / check', 'Old (pg)', 'New (mysql)', ''),
        ];
        foreach ($imp->counts as $name => $c) {
            $lines[] = sprintf('%-44s %12s %12s  %s', $name, $c['source'], $c['imported'], (string) $c['source'] === (string) $c['imported'] ? 'OK' : 'DIFF');
        }
        if ($media !== null) {
            $lines[] = '';
            $lines[] = 'Media files copied: ' . $imp->media['copied'];
            $lines[] = 'Files referenced by the database: ' . $imp->media['referenced'];
            $lines[] = 'Referenced but missing in backup: ' . count($imp->media['missing']);
            $lines[] = 'In backup but not referenced: ' . count($imp->media['unreferenced']);
            if ($imp->media['missing'] !== []) {
                $byDay = [];
                foreach ($imp->media['missing'] as $p) {
                    $day = implode('-', array_slice(explode('/', $p), 1, 3));
                    $byDay[$day] = ($byDay[$day] ?? 0) + 1;
                }
                ksort($byDay);
                $lines[] = '  Missing by upload day: ' . implode(', ', array_map(fn ($d, $n) => "{$d}: {$n}", array_keys($byDay), $byDay));
            }
        }
        $lines[] = '';
        $lines = [...$lines, ...$imp->log];
        if ($imp->problems !== []) {
            $lines[] = '';
            $lines[] = 'PROBLEMS:';
            foreach ($imp->problems as $p) {
                $lines[] = '  - ' . $p;
            }
        }
        return implode(PHP_EOL, $lines) . PHP_EOL;
    }
}
