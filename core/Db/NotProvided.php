<?php

declare(strict_types=1);

namespace Core\Db;

/** Sentinel for "no default given" (django.db.models.NOT_PROVIDED). */
final class NotProvided
{
    private static ?self $instance = null;

    private function __construct()
    {
    }

    public static function instance(): self
    {
        return self::$instance ??= new self();
    }
}
