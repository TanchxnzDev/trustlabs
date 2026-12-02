<?php

declare(strict_types=1);

namespace Core\Console\Commands;

use Core\Console\Command;
use Core\Db\DB;
use Core\Db\Model;

/** System check: extensions, folders, database, model metadata. */
final class CheckCommand extends Command
{
    public string $name = 'check';
    public string $help = 'Check PHP extensions, writable folders, database and models';

    public function handle(array $args, array $options): int
    {
        $problems = 0;
        foreach (['pdo_mysql', 'mbstring', 'bcmath', 'gd', 'zip', 'fileinfo', 'intl', 'curl', 'openssl'] as $ext) {
            if (!extension_loaded($ext)) {
                $this->error("Missing PHP extension: {$ext}");
                $problems++;
            }
        }
        foreach (['storage/cache', 'storage/logs', 'storage/sessions', 'storage/media'] as $dir) {
            if (!is_writable(base_path($dir))) {
                $this->error("Not writable: {$dir}");
                $problems++;
            }
        }
        try {
            DB::connection()->scalar('SELECT 1');
        } catch (\Throwable $e) {
            $this->error('Database: ' . $e->getMessage());
            $problems++;
        }
        foreach ((array) settings('INSTALLED_APPS', []) as $label => $dir) {
            foreach (glob(rtrim($dir, '/\\') . '/Models/*.php') ?: [] as $file) {
                $class = 'Apps\\' . $label . '\\Models\\' . basename($file, '.php');
                if (class_exists($class) && is_subclass_of($class, Model::class) && !(new \ReflectionClass($class))->isAbstract()) {
                    try {
                        $class::meta();
                    } catch (\Throwable $e) {
                        $this->error("{$class}: " . $e->getMessage());
                        $problems++;
                    }
                }
            }
        }
        if ($problems === 0) {
            $this->success('System check identified no issues.');
            return 0;
        }
        $this->error("System check found {$problems} issue(s).");
        return 1;
    }
}
