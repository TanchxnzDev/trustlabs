<?php

declare(strict_types=1);

use Apps\accounts\Models\Branch;
use Apps\accounts\Models\StaffUser;
use Core\Migrations\Migration;
use Core\Migrations\Schema;

return new class extends Migration {
    public function up(Schema $schema): void
    {
        $schema->createModel(Branch::class);
        $schema->createModel(StaffUser::class);
    }

    public function down(Schema $schema): void
    {
        $schema->deleteModel(StaffUser::class);
        $schema->deleteModel(Branch::class);
    }
};
