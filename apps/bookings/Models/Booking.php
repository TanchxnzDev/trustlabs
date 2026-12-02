<?php

declare(strict_types=1);

namespace Apps\bookings\Models;

use Apps\accounts\Models\Branch;
use Apps\accounts\Models\StaffUser;
use Apps\catalog\Models\PromoCode;
use Apps\catalog\Models\ServiceType;
use Apps\customers\Models\Customer;
use Core\Db\Fields\CharField;
use Core\Db\Fields\DateField;
use Core\Db\Fields\DateTimeField;
use Core\Db\Fields\DecimalField;
use Core\Db\Fields\ForeignKey;
use Core\Db\Fields\JSONField;
use Core\Db\Fields\TextField;
use Core\Db\Fields\TimeField;
use Core\Db\Fields\UUIDField;
use Core\Db\Model;
use Core\Db\QuerySet;

/**
 * @property int $id
 * @property int $customer_id
 * @property Customer $customer
 * @property int $branch_id
 * @property Branch $branch
 * @property \DateTimeImmutable $booking_date
 * @property string $booking_time
 * @property int $service_type_id
 * @property ServiceType $service_type
 * @property string $category
 * @property string $brand_name
 * @property string $model
 * @property string $note
 * @property string $status
 * @property string $service_package
 * @property array $price_snapshot
 * @property ?int $promo_code_id
 * @property ?PromoCode $promo_code
 * @property string $promo_code_str
 * @property string $payment_status
 * @property string $payment_method
 * @property string $payment_evidence
 * @property string $request_fingerprint
 * @property ?string $request_key
 * @property string $delivery_method
 * @property string $shipping_fee
 * @property string $return_address_name
 * @property string $return_phone
 * @property string $return_address_detail
 * @property string $return_subdistrict
 * @property string $return_district
 * @property string $return_province
 * @property string $return_postal_code
 * @property ?string $cancel_reason
 * @property ?int $cancelled_by_id
 * @property ?StaffUser $cancelled_by
 * @property ?\DateTimeImmutable $cancelled_at
 * @property \DateTimeImmutable $created_at
 */
final class Booking extends Model
{
    public const STATUS_CHOICES = [
        'pending' => 'Pending',
        'confirmed' => 'Confirmed',
        'cancelled' => 'Cancelled',
        'completed' => 'Completed',
    ];
    public const DELIVERY_METHOD_CHOICES = [
        'self_pickup' => 'มารับด้วยตัวเอง',
        'shipping' => 'จัดส่งพัสดุ',
    ];

    protected static string $table = 'bookings';

    protected static function fields(): array
    {
        return [
            'customer' => new ForeignKey(Customer::class, on_delete: ForeignKey::CASCADE, related_name: 'bookings'),
            'branch' => new ForeignKey(Branch::class, on_delete: ForeignKey::PROTECT),
            'booking_date' => new DateField(),
            'booking_time' => new TimeField(),
            'service_type' => new ForeignKey(ServiceType::class, on_delete: ForeignKey::PROTECT),
            'category' => new CharField(max_length: 50, blank: true, default: 'BAG'),
            'brand_name' => new CharField(max_length: 100, blank: true, default: ''),
            'model' => new CharField(max_length: 100, blank: true, default: ''),
            'note' => new TextField(blank: true, default: ''),
            'status' => new CharField(max_length: 20, choices: self::STATUS_CHOICES, default: 'pending'),
            'service_package' => new CharField(max_length: 20, blank: true, default: ''),
            'price_snapshot' => new JSONField(default: fn () => [], blank: true),
            'promo_code' => new ForeignKey(PromoCode::class, on_delete: ForeignKey::SET_NULL, null: true, blank: true, related_name: 'bookings'),
            'promo_code_str' => new CharField(max_length: 50, blank: true, default: ''),
            'payment_status' => new CharField(max_length: 20, default: 'unpaid'),
            'payment_method' => new CharField(max_length: 20, blank: true, default: ''),
            'payment_evidence' => new TextField(blank: true, default: ''),
            'request_fingerprint' => new CharField(max_length: 64, blank: true, default: ''),
            'request_key' => new UUIDField(null: true, blank: true, unique: true),
            'delivery_method' => new CharField(max_length: 20, choices: self::DELIVERY_METHOD_CHOICES, default: 'self_pickup'),
            'shipping_fee' => new DecimalField(max_digits: 8, decimal_places: 2, default: '0'),
            'return_address_name' => new CharField(max_length: 255, blank: true, default: ''),
            'return_phone' => new CharField(max_length: 20, blank: true, default: ''),
            'return_address_detail' => new TextField(blank: true, default: ''),
            'return_subdistrict' => new CharField(max_length: 100, blank: true, default: ''),
            'return_district' => new CharField(max_length: 100, blank: true, default: ''),
            'return_province' => new CharField(max_length: 100, blank: true, default: ''),
            'return_postal_code' => new CharField(max_length: 10, blank: true, default: ''),
            'cancel_reason' => new TextField(blank: true, null: true),
            'cancelled_by' => new ForeignKey(StaffUser::class, on_delete: ForeignKey::SET_NULL, null: true, blank: true, related_name: 'cancelled_bookings'),
            'cancelled_at' => new DateTimeField(null: true, blank: true),
            'created_at' => new DateTimeField(auto_now_add: true),
        ];
    }

    /** booking.photos */
    public function photos(): QuerySet
    {
        return BookingPhoto::objects()->filter(['booking' => $this]);
    }

    public function getCustomerName(): string
    {
        return $this->customer?->full_name ?? '';
    }

    public function getCustomerEmail(): string
    {
        return (string) ($this->customer?->email ?? '');
    }

    public function getCustomerPhone(): string
    {
        return $this->customer?->phone_number ?? '';
    }

    public function getCustomerLine(): string
    {
        return (string) ($this->customer?->line_id ?? '');
    }

    public function __toString(): string
    {
        return "Booking #{$this->id} - " . $this->getCustomerName();
    }
}
