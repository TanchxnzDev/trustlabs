<?php

declare(strict_types=1);

namespace Core\Console\Commands;

use Core\Console\Command;
use Core\Migrations\Migrator;

/** Creates an empty migration file to fill in (schema changes are written by hand). */
final class MakeMigrationCommand extends Command
{
    public string $name = 'makemigration';
    public string $help = 'Create an empty migration: makemigration <app> <name>';

    public function handle(array $args, array $options): int
    {
        [$app, $name] = array_pad($args, 2, null);
        $apps = (array) settings('INSTALLED_APPS', []);
        if ($app === null || !isset($apps[$app])) {
            $this->error('Usage: makemigration <app> <name>. Apps: ' . implode(', ', array_keys($apps)));
            return 1;
        }
        $dir = rtrim($apps[$app], '/\\') . '/migrations';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $file = $dir . '/' . Migrator::nextFileName($apps[$app], $name ?? 'auto');
        file_put_contents($file, <<<'PHP'
<?php

declare(strict_types=1);

use Core\Migrations\Migration;
use Core\Migrations\Schema;

return new class extends Migration {
    public array $dependencies = [];

    public function up(Schema $schema): void
    {
        // $schema->createModel(Model::class);
        // $schema->addField(Model::class, 'field_name');
    }
};

PHP);
        $this->success("Created {$file}");
        return 0;
    }
}
