<?php

declare(strict_types=1);

namespace Apps\jobs\Models;

use Apps\accounts\Models\StaffUser;
use Apps\bookings\Models\Booking;
use Core\Db\Fields\CharField;
use Core\Db\Fields\DateTimeField;
use Core\Db\Fields\ForeignKey;
use Core\Db\Fields\JSONField;
use Core\Db\Model;

/**
 * Audit trail of workflow actions.
 *
 * @property int $id
 * @property ?int $booking_id
 * @property ?Booking $booking
 * @property ?int $job_id
 * @property ?Job $job
 * @property int $actor_id
 * @property StaffUser $actor
 * @property string $action
 * @property array $detail
 * @property \DateTimeImmutable $created_at
 */
final class WorkflowEvent extends Model
{
    protected static string $table = 'api_workflowevent';

    protected static function fields(): array
    {
        return [
            'booking' => new ForeignKey(Booking::class, on_delete: ForeignKey::CASCADE, null: true, blank: true),
            'job' => new ForeignKey(Job::class, on_delete: ForeignKey::CASCADE, null: true, blank: true),
            'actor' => new ForeignKey(StaffUser::class, on_delete: ForeignKey::PROTECT),
            'action' => new CharField(max_length: 50),
            'detail' => new JSONField(default: fn () => []),
            'created_at' => new DateTimeField(auto_now_add: true),
        ];
    }
}
