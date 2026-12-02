<?php

declare(strict_types=1);

namespace Core;

use Core\Conf\Settings;
use Core\Http\Kernel;
use Core\Routing\Router;
use Dotenv\Dotenv;

/** Bootstraps settings, time zone, routes and the HTTP kernel. */
final class App
{
    private static bool $booted = false;

    public static function boot(?string $envFile = null): void
    {
        if (self::$booted) {
            return;
        }
        $root = base_path();
        if (is_file($root . '/' . ($envFile ?? '.env'))) {
            Dotenv::createImmutable($root, $envFile ?? '.env')->safeLoad();
        }
        Settings::loadFile($root . '/config/settings.php');
        date_default_timezone_set('UTC');
        mb_internal_encoding('UTF-8');
        self::$booted = true;
    }

    public static function kernel(): Kernel
    {
        self::boot();
        $router = new Router();
        Router::setInstance($router);
        (static function (Router $router): void {
            require base_path('config/urls.php');
        })($router);
        return new Kernel($router, (array) settings('MIDDLEWARE', []), (array) settings('ROUTE_MIDDLEWARE', []));
    }

    /** Re-read settings (tests). */
    public static function reset(): void
    {
        self::$booted = false;
    }
}
