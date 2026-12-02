<?php

declare(strict_types=1);

namespace Apps\legacy;

/**
 * Reads a plain-text pg_dump file (the .sql backup) without PostgreSQL installed:
 * CREATE TABLE definitions, UNIQUE constraints and COPY ... FROM stdin data blocks.
 */
final class PgDump
{
    /** @var array<string, array<string, array{type:string, nullable:bool}>> table => column => info */
    public array $tables = [];
    /** @var array<string, list<list<string>>> table => list of unique column sets */
    public array $uniques = [];
    /** @var array<string, int> sequence values from setval() */
    public array $sequences = [];

    public function __construct(private readonly string $file)
    {
        if (!is_file($file)) {
            throw new \RuntimeException("Dump file not found: {$file}");
        }
        $this->parseSchema();
    }

    private function parseSchema(): void
    {
        $sql = (string) file_get_contents($this->file);
        if (preg_match_all('/CREATE TABLE public\.(\w+) \((.*?)\n\);/s', $sql, $m, PREG_SET_ORDER)) {
            foreach ($m as [, $table, $body]) {
                $cols = [];
                foreach (preg_split('/,\n/', trim($body)) as $line) {
                    $line = trim($line);
                    if ($line === '' || str_starts_with($line, 'CONSTRAINT')) {
                        continue;
                    }
                    if (!preg_match('/^"?(\w+)"?\s+(.+)$/', $line, $c)) {
                        continue;
                    }
                    $def = $c[2];
                    $cols[$c[1]] = [
                        'type' => trim((string) preg_replace('/\s+(NOT NULL|NULL|DEFAULT .*)$/', '', preg_replace('/\s+NOT NULL$/', '', $def))),
                        'nullable' => !str_contains($def, 'NOT NULL'),
                    ];
                }
                $this->tables[$table] = $cols;
            }
        }
        if (preg_match_all('/ALTER TABLE ONLY public\.(\w+)\s+ADD CONSTRAINT \w+ UNIQUE \(([^)]+)\)/', $sql, $u, PREG_SET_ORDER)) {
            foreach ($u as [, $table, $cols]) {
                $this->uniques[$table][] = array_map(fn ($c) => trim($c, ' "'), explode(',', $cols));
            }
        }
        if (preg_match_all("/setval\('public\.(\w+)', (\d+), (true|false)\)/", $sql, $s, PREG_SET_ORDER)) {
            foreach ($s as [, $seq, $value]) {
                $this->sequences[$seq] = (int) $value;
            }
        }
    }

    /**
     * Rows of one table's COPY block, as column => value (null for \N).
     * @return \Generator<int, array<string, ?string>>
     */
    public function rows(string $table): \Generator
    {
        $fh = fopen($this->file, 'rb');
        $columns = null;
        try {
            while (($line = fgets($fh)) !== false) {
                if ($columns === null) {
                    if (preg_match('/^COPY public\.' . preg_quote($table, '/') . ' \(([^)]*)\) FROM stdin;/', $line, $m)) {
                        $columns = array_map(fn ($c) => trim($c, ' "'), explode(',', $m[1]));
                    }
                    continue;
                }
                $line = rtrim($line, "\r\n");
                if ($line === '\\.') {
                    return;
                }
                $values = array_map([self::class, 'unescape'], explode("\t", $line));
                if (count($values) !== count($columns)) {
                    throw new \RuntimeException("Column count mismatch in {$table}");
                }
                yield array_combine($columns, $values);
            }
        } finally {
            fclose($fh);
        }
    }

    /** @return list<string> tables that have a COPY block */
    public function dataTables(): array
    {
        preg_match_all('/^COPY public\.(\w+) /m', (string) file_get_contents($this->file), $m);
        return $m[1];
    }

    /** PostgreSQL COPY text format escapes. */
    public static function unescape(string $value): ?string
    {
        if ($value === '\\N') {
            return null;
        }
        if (!str_contains($value, '\\')) {
            return $value;
        }
        return preg_replace_callback('/\\\\(?:([0-7]{1,3})|x([0-9A-Fa-f]{1,2})|(.))/s', function (array $m): string {
            if (($m[1] ?? '') !== '') {
                return chr(octdec($m[1]));
            }
            if (($m[2] ?? '') !== '') {
                return chr(hexdec($m[2]));
            }
            return match ($m[3]) {
                'b' => "\x08",
                'f' => "\f",
                'n' => "\n",
                'r' => "\r",
                't' => "\t",
                'v' => "\v",
                default => $m[3],
            };
        }, $value);
    }
}
