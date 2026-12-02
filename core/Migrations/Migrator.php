<?php

declare(strict_types=1);

namespace Core\Migrations;

use Core\Db\Connection;

/**
 * Finds migrations in <app dir>/migrations/NNNN_name.php, orders them by dependencies,
 * applies the missing ones and records them in core_migrations (django_migrations).
 */
final class Migrator
{
    private const TABLE = 'core_migrations';

    /** @var array<string, array{app:string,name:string,file:string,migration:Migration,deps:list<string>}> */
    private array $graph = [];

    /**
     * @param array<string, string> $apps app label => app directory
     */
    public function __construct(private readonly Connection $conn, private readonly array $apps)
    {
    }

    public function ensureTable(): void
    {
        $this->conn->unprepared('CREATE TABLE IF NOT EXISTS `' . self::TABLE . '` (
            `id` BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `app` VARCHAR(100) NOT NULL,
            `name` VARCHAR(255) NOT NULL,
            `applied` DATETIME(6) NOT NULL,
            UNIQUE KEY `core_migrations_app_name_uniq` (`app`, `name`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin');
    }

    /** @return array<string, true> "app.name" => true */
    public function applied(): array
    {
        $this->ensureTable();
        $out = [];
        foreach ($this->conn->select('SELECT app, name FROM `' . self::TABLE . '`') as $row) {
            $out[$row['app'] . '.' . $row['name']] = true;
        }
        return $out;
    }

    /** @return list<string> keys "app.name" in run order */
    public function plan(): array
    {
        $this->load();
        $order = [];
        $state = [];
        $visit = function (string $key) use (&$visit, &$order, &$state): void {
            if (($state[$key] ?? 0) === 2) {
                return;
            }
            if (($state[$key] ?? 0) === 1) {
                throw new \RuntimeException("Circular migration dependency at {$key}");
            }
            $state[$key] = 1;
            foreach ($this->graph[$key]['deps'] as $dep) {
                if (!isset($this->graph[$dep])) {
                    throw new \RuntimeException("Migration {$key} depends on missing {$dep}");
                }
                $visit($dep);
            }
            $state[$key] = 2;
            $order[] = $key;
        };
        foreach (array_keys($this->graph) as $key) {
            $visit($key);
        }
        return $order;
    }

    /**
     * Apply pending migrations.
     * @param callable(string): void|null $output
     * @return list<string> applied keys
     */
    public function migrate(?callable $output = null, bool $fake = false): array
    {
        $applied = $this->applied();
        $done = [];
        foreach ($this->plan() as $key) {
            if (isset($applied[$key])) {
                continue;
            }
            $node = $this->graph[$key];
            $output && $output("  Applying {$key}...");
            if (!$fake) {
                $node['migration']->up(new Schema($this->conn));
            }
            $this->conn->execute(
                'INSERT INTO `' . self::TABLE . '` (app, name, applied) VALUES (?, ?, ?)',
                [$node['app'], $node['name'], now()->format('Y-m-d H:i:s.u')],
            );
            $done[] = $key;
            $output && $output('    OK' . ($fake ? ' (faked)' : ''));
        }
        return $done;
    }

    /** @return list<array{key:string, applied:bool}> */
    public function status(): array
    {
        $applied = $this->applied();
        return array_map(fn (string $k) => ['key' => $k, 'applied' => isset($applied[$k])], $this->plan());
    }

    private function load(): void
    {
        if ($this->graph !== []) {
            return;
        }
        foreach ($this->apps as $app => $dir) {
            $files = glob(rtrim($dir, '/\\') . '/migrations/[0-9][0-9][0-9][0-9]_*.php') ?: [];
            sort($files);
            $previous = null;
            foreach ($files as $file) {
                $name = basename($file, '.php');
                $migration = (static fn (string $f) => require $f)($file);
                if (!$migration instanceof Migration) {
                    throw new \RuntimeException("{$file} must return a Migration instance");
                }
                $deps = array_map(fn (array $d) => $d[0] . '.' . $d[1], $migration->dependencies);
                if ($previous !== null) {
                    $deps[] = "{$app}.{$previous}";
                }
                $this->graph["{$app}.{$name}"] = [
                    'app' => $app,
                    'name' => $name,
                    'file' => $file,
                    'migration' => $migration,
                    'deps' => array_values(array_unique($deps)),
                ];
                $previous = $name;
            }
        }
    }

    /** Next file name for "makemigration <app> <name>". */
    public static function nextFileName(string $appDir, string $name): string
    {
        $files = glob(rtrim($appDir, '/\\') . '/migrations/[0-9][0-9][0-9][0-9]_*.php') ?: [];
        $max = 0;
        foreach ($files as $f) {
            $max = max($max, (int) substr(basename($f), 0, 4));
        }
        $slug = strtolower(trim((string) preg_replace('/[^A-Za-z0-9]+/', '_', $name), '_')) ?: 'auto';
        return sprintf('%04d_%s.php', $max + 1, $slug);
    }
}
