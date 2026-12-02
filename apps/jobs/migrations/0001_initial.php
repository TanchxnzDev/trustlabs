<?php

declare(strict_types=1);

use Apps\jobs\Models\Job;
use Apps\jobs\Models\WorkflowEvent;
use Core\Migrations\Migration;
use Core\Migrations\Schema;

return new class extends Migration {
    public array $dependencies = [['bookings', '0001_initial']];

    public function up(Schema $schema): void
    {
        $schema->createModel(Job::class);
        $schema->createModel(WorkflowEvent::class);
    }
};
