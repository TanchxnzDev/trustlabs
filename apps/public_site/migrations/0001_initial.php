<?php

declare(strict_types=1);

use Apps\public_site\Models\Contact;
use Apps\public_site\Models\Partner;
use Core\Migrations\Migration;
use Core\Migrations\Schema;

return new class extends Migration {
    public function up(Schema $schema): void
    {
        $schema->createModel(Contact::class);
        $schema->createModel(Partner::class);
    }
};
