<?php

declare(strict_types=1);

use Apps\customers\Models\CreditEntry;
use Apps\customers\Models\Customer;
use Apps\customers\Models\TopupRequest;
use Core\Migrations\Migration;
use Core\Migrations\Schema;

return new class extends Migration {
    public array $dependencies = [['accounts', '0001_initial'], ['catalog', '0001_initial']];

    public function up(Schema $schema): void
    {
        $schema->createModel(Customer::class);
        $schema->createModel(TopupRequest::class);
        $schema->createModel(CreditEntry::class);
    }
};
