<?php

declare(strict_types=1);

namespace Core\Console\Commands;

use Core\Console\Command;
use Core\Db\DB;
use Core\Migrations\Migrator;

final class MigrateCommand extends Command
{
    public string $name = 'migrate';
    public string $help = 'Apply pending migrations (--fake records them without running)';

    public function handle(array $args, array $options): int
    {
        $migrator = new Migrator(DB::connection(), (array) settings('INSTALLED_APPS', []));
        $this->line('Operations to perform: apply pending migrations on ' . DB::connection()->databaseName());
        $done = $migrator->migrate(fn (string $l) => $this->line($l), isset($options['fake']));
        $this->success($done === [] ? 'No migrations to apply.' : count($done) . ' migration(s) applied.');
        return 0;
    }
}
