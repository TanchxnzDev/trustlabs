<?php

declare(strict_types=1);

namespace Core\Conf;

use RuntimeException;

/** Holds the merged config/settings.php array (django.conf.settings). */
final class Settings
{
    private static array $values = [];
    private static bool $loaded = false;

    public static function load(array $values): void
    {
        self::$values = $values;
        self::$loaded = true;
    }

    public static function loadFile(string $file): void
    {
        $values = require $file;
        if (!is_array($values)) {
            throw new RuntimeException("Settings file must return an array: {$file}");
        }
        self::load($values);
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return self::$values[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        self::$values[$key] = $value;
    }

    public static function all(): array
    {
        return self::$values;
    }

    public static function isLoaded(): bool
    {
        return self::$loaded;
    }
}
