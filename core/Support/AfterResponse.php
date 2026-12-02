<?php

declare(strict_types=1);

namespace Core\Support;

use Core\Http\Kernel;

/**
 * Run slow side jobs (email, LINE push) after the response is sent, like the old background
 * threads. Failures are logged and never reach the user.
 */
final class AfterResponse
{
    /** @var list<callable> */
    private static array $jobs = [];
    private static bool $registered = false;
    /** Tests set this to run jobs immediately. */
    public static bool $sync = false;

    public static function run(callable $job): void
    {
        if (self::$sync || PHP_SAPI === 'cli') {
            self::safely($job);
            return;
        }
        self::$jobs[] = $job;
        if (!self::$registered) {
            self::$registered = true;
            register_shutdown_function(static function (): void {
                // Send the page first, then run the jobs (PHP-FPM, or LiteSpeed on Hostinger).
                if (function_exists('fastcgi_finish_request')) {
                    fastcgi_finish_request();
                } elseif (function_exists('litespeed_finish_request')) {
                    litespeed_finish_request();
                }
                foreach (self::$jobs as $j) {
                    self::safely($j);
                }
            });
        }
    }

    private static function safely(callable $job): void
    {
        try {
            $job();
        } catch (\Throwable $e) {
            Kernel::log($e);
        }
    }
}
