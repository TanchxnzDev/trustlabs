<?php

declare(strict_types=1);

use Apps\certificates\Models\Certificate;
use Apps\certificates\Models\CertificateSendLog;
use Core\Migrations\Migration;
use Core\Migrations\Schema;

return new class extends Migration {
    public array $dependencies = [['jobs', '0001_initial']];

    public function up(Schema $schema): void
    {
        $schema->createModel(Certificate::class);
        $schema->createModel(CertificateSendLog::class);
    }
};
