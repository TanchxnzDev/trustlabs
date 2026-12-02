<?php

declare(strict_types=1);

// Front controller: every request that is not a real file under public/ comes here.

if (PHP_SAPI === 'cli-server') {
    // `php -S` dev server: let it serve existing static files directly.
    $file = realpath(__DIR__ . rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH)));
    if ($file !== false && str_starts_with($file, __DIR__ . DIRECTORY_SEPARATOR) && is_file($file) && !str_ends_with($file, '.php')) {
        return false;
    }
}

require dirname(__DIR__) . '/vendor/autoload.php';

$kernel = Core\App::kernel();
$response = $kernel->handle(Core\Http\Request::capture());
$response->send();
