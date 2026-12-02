<?php

declare(strict_types=1);

use Apps\bookings\Models\Booking;
use Apps\bookings\Models\BookingPhoto;
use Apps\bookings\Models\CancellationRequest;
use Core\Migrations\Migration;
use Core\Migrations\Schema;

return new class extends Migration {
    public array $dependencies = [['accounts', '0001_initial'], ['catalog', '0001_initial'], ['customers', '0001_initial']];

    public function up(Schema $schema): void
    {
        $schema->createModel(Booking::class);
        $schema->createModel(BookingPhoto::class);
        $schema->createModel(CancellationRequest::class);
    }
};
