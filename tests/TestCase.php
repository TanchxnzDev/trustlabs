<?php

declare(strict_types=1);

namespace Tests;

use Core\Db\DB;

/** Each test runs inside a transaction that is rolled back (django.test.TestCase). */
abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Uploaded files go to a throwaway folder, never the real storage/media.
        \Core\Conf\Settings::set('MEDIA_ROOT', sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'trustlab-test-media');
        // Error and mail logs too (the dev server's storage/logs stays clean).
        $logs = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'trustlab-test-logs';
        if (!is_dir($logs)) {
            @mkdir($logs, 0775, true);
        }
        \Core\Conf\Settings::set('LOG_DIR', $logs);
        DB::connection()->begin();
    }

    protected function tearDown(): void
    {
        $conn = DB::connection();
        while ($conn->inTransaction()) {
            $conn->rollBack();
        }
        parent::tearDown();
    }
}
