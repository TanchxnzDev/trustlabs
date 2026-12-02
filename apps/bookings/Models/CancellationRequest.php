<?php

declare(strict_types=1);

namespace Apps\bookings\Models;

use Apps\accounts\Models\StaffUser;
use Core\Db\Fields\CharField;
use Core\Db\Fields\DateTimeField;
use Core\Db\Fields\DecimalField;
use Core\Db\Fields\ForeignKey;
use Core\Db\Fields\OneToOneField;
use Core\Db\Fields\TextField;
use Core\Db\Model;

/**
 * @property int $id
 * @property int $booking_id
 * @property Booking $booking
 * @property string $reason
 * @property string $status
 * @property ?int $requested_by_id
 * @property ?StaffUser $requested_by
 * @property ?int $reviewed_by_id
 * @property ?StaffUser $reviewed_by
 * @property string $refund_amount
 * @property string $refund_status
 * @property string $refund_reference
 * @property \DateTimeImmutable $created_at
 */
final class CancellationRequest extends Model
{
    protected static string $table = 'api_cancellationrequest';

    protected static function fields(): array
    {
        return [
            'booking' => new OneToOneField(Booking::class, on_delete: ForeignKey::CASCADE),
            'reason' => new TextField(),
            'status' => new CharField(max_length: 20, default: 'pending'),
            'requested_by' => new ForeignKey(StaffUser::class, on_delete: ForeignKey::SET_NULL, null: true, blank: true, related_name: 'cancellation_requests'),
            'reviewed_by' => new ForeignKey(StaffUser::class, on_delete: ForeignKey::SET_NULL, null: true, blank: true, related_name: 'cancellation_reviews'),
            'refund_amount' => new DecimalField(max_digits: 12, decimal_places: 2, default: '0'),
            'refund_status' => new CharField(max_length: 20, default: 'not_required'),
            'refund_reference' => new CharField(max_length: 255, blank: true, default: ''),
            'created_at' => new DateTimeField(auto_now_add: true),
        ];
    }
}
