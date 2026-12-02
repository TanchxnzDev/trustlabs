<?php

declare(strict_types=1);

namespace Core\Console;

use Core\Console\Commands\ChangePasswordCommand;
use Core\Console\Commands\CheckCommand;
use Core\Console\Commands\CreateSuperuserCommand;
use Core\Console\Commands\MakeMigrationCommand;
use Core\Console\Commands\MigrateCommand;
use Core\Console\Commands\RunServerCommand;
use Core\Console\Commands\ShowMigrationsCommand;

/** php manage.php <command> [args] [--options] */
final class Application
{
    /** @var array<string, Command> */
    private array $commands = [];

    public function __construct()
    {
        foreach ([
            new MigrateCommand(),
            new ShowMigrationsCommand(),
            new MakeMigrationCommand(),
            new CreateSuperuserCommand(),
            new ChangePasswordCommand(),
            new CheckCommand(),
            new RunServerCommand(),
        ] as $cmd) {
            $this->add($cmd);
        }
        // App commands: apps/<app>/Commands/*Command.php
        foreach ((array) settings('INSTALLED_APPS', []) as $label => $dir) {
            foreach (glob(rtrim($dir, '/\\') . '/Commands/*Command.php') ?: [] as $file) {
                $class = 'Apps\\' . $label . '\\Commands\\' . basename($file, '.php');
                if (class_exists($class)) {
                    $this->add(new $class());
                }
            }
        }
    }

    public function add(Command $command): void
    {
        $this->commands[$command->name] = $command;
    }

    /** @param list<string> $argv */
    public function run(array $argv): int
    {
        $name = $argv[1] ?? 'help';
        if ($name === 'help' || $name === '--help' || !isset($this->commands[$name])) {
            if ($name !== 'help' && $name !== '--help') {
                fwrite(STDERR, "Unknown command: {$name}\n\n");
            }
            fwrite(STDOUT, "Usage: php manage.php <command> [options]\n\nAvailable commands:\n");
            ksort($this->commands);
            foreach ($this->commands as $cmd) {
                fwrite(STDOUT, sprintf("  %-22s %s\n", $cmd->name, $cmd->help));
            }
            return $name === 'help' || $name === '--help' ? 0 : 1;
        }
        $args = [];
        $options = [];
        foreach (array_slice($argv, 2) as $arg) {
            if (str_starts_with($arg, '--')) {
                [$k, $v] = array_pad(explode('=', substr($arg, 2), 2), 2, true);
                $options[$k] = $v;
            } else {
                $args[] = $arg;
            }
        }
        return $this->commands[$name]->handle($args, $options);
    }
}
