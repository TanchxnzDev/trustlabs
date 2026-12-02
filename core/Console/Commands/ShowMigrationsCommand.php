<?php

declare(strict_types=1);

namespace Core\Console\Commands;

use Core\Console\Command;
use Core\Db\DB;
use Core\Migrations\Migrator;

final class ShowMigrationsCommand extends Command
{
    public string $name = 'showmigrations';
    public string $help = 'List migrations and whether they are applied';

    public function handle(array $args, array $options): int
    {
        $migrator = new Migrator(DB::connection(), (array) settings('INSTALLED_APPS', []));
        foreach ($migrator->status() as $row) {
            $this->line(($row['applied'] ? ' [X] ' : ' [ ] ') . $row['key']);
        }
        return 0;
    }
}
