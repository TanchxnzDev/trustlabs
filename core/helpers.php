<?php

declare(strict_types=1);

use Core\Conf\Settings;
use Core\Routing\Router;

if (!function_exists('base_path')) {
    function base_path(string $path = ''): string
    {
        $root = dirname(__DIR__);
        return $path === '' ? $root : $root . DIRECTORY_SEPARATOR . ltrim($path, '/\\');
    }
}

if (!function_exists('env')) {
    /** Read an environment variable with simple type casting ("true"/"false"/"null"). */
    function env(string $key, mixed $default = null): mixed
    {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
        if ($value === false || $value === null) {
            return $default;
        }
        return match (strtolower((string) $value)) {
            'true' => true,
            'false' => false,
            'null' => null,
            'empty' => '',
            default => $value,
        };
    }
}

if (!function_exists('settings')) {
    /** Django-style settings access: settings('DEBUG'). */
    function settings(?string $key = null, mixed $default = null): mixed
    {
        return $key === null ? Settings::all() : Settings::get($key, $default);
    }
}

if (!function_exists('e')) {
    /** HTML-escape a value (for code paths that do not go through Twig). */
    function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('url')) {
    /** Reverse a named route, like Django's reverse(). */
    function url(string $name, array $params = [], array $query = []): string
    {
        return Router::instance()->reverse($name, $params, $query);
    }
}

if (!function_exists('now')) {
    /** Current time in UTC (the storage time zone). */
    function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
}

if (!function_exists('local_tz')) {
    function local_tz(): DateTimeZone
    {
        return new DateTimeZone((string) settings('TIME_ZONE', 'Asia/Bangkok'));
    }
}

if (!function_exists('localtime_of')) {
    /** Convert a stored (UTC) datetime into the display time zone, like django.utils.timezone.localtime. */
    function localtime_of(?DateTimeInterface $dt): ?DateTimeImmutable
    {
        if ($dt === null) {
            return null;
        }
        return DateTimeImmutable::createFromInterface($dt)->setTimezone(local_tz());
    }
}
