<?php

declare(strict_types=1);

namespace Core\Migrations;

/**
 * A migration file returns an instance of this class:
 *
 *   // apps/catalog/migrations/0001_initial.php
 *   return new class extends Migration {
 *       public array $dependencies = [['accounts', '0001_initial']];
 *       public function up(Schema $schema): void { $schema->createModel(Brand::class); }
 *   };
 *
 * Within an app, each migration depends on the previous one automatically.
 */
abstract class Migration
{
    /** @var list<array{0:string,1:string}> [app, name] */
    public array $dependencies = [];

    abstract public function up(Schema $schema): void;

    /** Optional: undo the migration (used by "migrate <app> zero"). */
    public function down(Schema $schema): void
    {
        throw new \RuntimeException(static::class . ' cannot be reversed');
    }
}
