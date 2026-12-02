<?php

declare(strict_types=1);

// Command-line entry point (like Django's manage.py): php manage.php help

require __DIR__ . '/vendor/autoload.php';

Core\App::boot();

exit((new Core\Console\Application())->run($argv));
