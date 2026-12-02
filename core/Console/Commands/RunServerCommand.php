<?php

declare(strict_types=1);

namespace Core\Console\Commands;

use Core\Console\Command;

/** runserver [host:port] using PHP's built-in web server (development only). */
final class RunServerCommand extends Command
{
    public string $name = 'runserver';
    public string $help = 'Start the development server (default localhost:8000)';

    public function handle(array $args, array $options): int
    {
        $addr = $args[0] ?? 'localhost:8000';
        $this->line("Starting development server at http://{$addr}/  (Ctrl+C to quit)");
        $cmd = escapeshellarg(PHP_BINARY) . ' -S ' . escapeshellarg($addr) . ' -t ' . escapeshellarg(base_path('public'))
            . ' ' . escapeshellarg(base_path('public/index.php'));
        passthru($cmd, $code);
        return (int) $code;
    }
}
