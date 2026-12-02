<?php

declare(strict_types=1);

/*
 * Test bootstrap: same as the app, but on the separate test database
 * (like Django's test runner creating test_<db>). All tables are rebuilt once per run.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use Core\App;
use Core\Conf\Settings;
use Core\Db\Connection;
use Core\Db\DB;
use Core\Migrations\Migrator;
use Core\Migrations\Schema;
use Tests\Fixtures\Author;
use Tests\Fixtures\Book;

App::boot();

$db = Settings::get('DATABASE');
$db['name'] = Settings::get('TEST_DATABASE_NAME', 'trustlab_test');
if ($db['name'] === Settings::get('DATABASE')['name']) {
    throw new RuntimeException('Refusing to run tests on the main database');
}
Settings::set('DATABASE', $db);
Settings::set('DEBUG', true);
Settings::set('PASSWORD_ITERATIONS', 1000); // fast hashing in tests
$conn = new Connection($db);
DB::setConnection($conn);

// Fresh schema.
$conn->unprepared('SET FOREIGN_KEY_CHECKS = 0');
foreach ($conn->select("SELECT TABLE_NAME AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()") as $row) {
    $conn->unprepared('DROP TABLE IF EXISTS `' . $row['t'] . '`');
}
$conn->unprepared('SET FOREIGN_KEY_CHECKS = 1');

(new Migrator($conn, (array) Settings::get('INSTALLED_APPS', [])))->migrate();

$schema = new Schema($conn);
$schema->createModel(Author::class);
$schema->createModel(Book::class);
