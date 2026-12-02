<?php

declare(strict_types=1);

use Apps\notifications\Models\StaffNotification;
use Core\Migrations\Migration;
use Core\Migrations\Schema;

return new class extends Migration {
    public function up(Schema $schema): void
    {
        $schema->createModel(StaffNotification::class);
    }
};
