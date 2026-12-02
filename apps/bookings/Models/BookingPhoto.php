<?php

declare(strict_types=1);

namespace Apps\bookings\Models;

use Core\Db\Fields\CharField;
use Core\Db\Fields\DateTimeField;
use Core\Db\Fields\ForeignKey;
use Core\Db\Fields\ImageField;
use Core\Db\Model;

/**
 * @property int $id
 * @property int $booking_id
 * @property Booking $booking
 * @property string $photo path under MEDIA_ROOT
 * @property string $photo_type
 * @property \DateTimeImmutable $uploaded_at
 */
final class BookingPhoto extends Model
{
    public const PHOTO_TYPE_CHOICES = [
        'customer' => 'Customer',
        'staff' => 'Staff',
    ];

    protected static string $table = 'booking_photos';

    protected static function fields(): array
    {
        return [
            'booking' => new ForeignKey(Booking::class, on_delete: ForeignKey::CASCADE, related_name: 'photos'),
            'photo' => new ImageField(upload_to: 'booking_photos/%Y/%m/%d/'),
            'photo_type' => new CharField(max_length: 10, choices: self::PHOTO_TYPE_CHOICES, default: 'staff'),
            'uploaded_at' => new DateTimeField(auto_now_add: true),
        ];
    }

    public function __toString(): string
    {
        return "Photo #{$this->id} for Booking #{$this->booking_id}";
    }
}
