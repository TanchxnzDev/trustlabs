<?php

declare(strict_types=1);

namespace Core\Console;

/** A manage.php command (django.core.management.BaseCommand). */
abstract class Command
{
    public string $name = '';
    public string $help = '';

    /** @var resource */
    protected $stdin;

    /**
     * @param list<string> $args positional arguments
     * @param array<string, string|bool> $options --key=value / --flag
     */
    abstract public function handle(array $args, array $options): int;

    protected function line(string $text = ''): void
    {
        fwrite(STDOUT, $text . PHP_EOL);
    }

    protected function success(string $text): void
    {
        $this->line("\033[32m{$text}\033[0m");
    }

    protected function error(string $text): void
    {
        fwrite(STDERR, "\033[31m{$text}\033[0m" . PHP_EOL);
    }

    protected function ask(string $question, bool $hidden = false): string
    {
        fwrite(STDOUT, $question . ' ');
        if ($hidden && DIRECTORY_SEPARATOR === '/' && function_exists('shell_exec')) {
            shell_exec('stty -echo');
            $value = trim((string) fgets(STDIN));
            shell_exec('stty echo');
            fwrite(STDOUT, PHP_EOL);
            return $value;
        }
        return trim((string) fgets(STDIN));
    }
}
