<?php

declare(strict_types=1);

namespace Apps\jobs\Models;

use Apps\accounts\Models\StaffUser;
use Apps\bookings\Models\Booking;
use Apps\catalog\Models\ServicePackage;
use Apps\customers\Models\Customer;
use Core\Db\Fields\BooleanField;
use Core\Db\Fields\CharField;
use Core\Db\Fields\DateTimeField;
use Core\Db\Fields\DecimalField;
use Core\Db\Fields\ForeignKey;
use Core\Db\Fields\JSONField;
use Core\Db\Fields\OneToOneField;
use Core\Db\Fields\TextField;
use Core\Db\Model;

/**
 * Inspection job (checklist and authentication result).
 *
 * @property int $id
 * @property ?int $booking_id
 * @property ?Booking $booking
 * @property int $customer_id
 * @property Customer $customer
 * @property string $category
 * @property string $brand
 * @property ?string $sub_category
 * @property string $model
 * @property string $color
 * @property string $material
 * @property ?string $serial_number
 * @property string $accessories
 * @property ?string $notes
 * @property ?string $expert_instruction
 * @property string $status
 * @property ?string $result
 * @property string $queue_no
 * @property array $price_snapshot
 * @property string $tag_code
 * @property ?int $result_recorded_by_id
 * @property ?StaffUser $result_recorded_by
 * @property string $expert_source
 * @property string $service_package
 * @property string $payment_method
 * @property string $payment_status
 * @property string $price
 * @property string $vat_amount
 * @property bool $express_service
 * @property string $shipping_status
 * @property ?string $tracking_number
 * @property ?string $cancel_reason
 * @property ?int $cancelled_by_id
 * @property ?StaffUser $cancelled_by
 * @property ?\DateTimeImmutable $cancelled_at
 * @property ?int $cancel_approved_by_id
 * @property ?StaffUser $cancel_approved_by
 * @property \DateTimeImmutable $created_at
 * @property \DateTimeImmutable $updated_at
 */
final class Job extends Model
{
    public const STATUS_CHOICES = [
        'pending' => 'Pending',
        'in_progress' => 'In Progress',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
    ];
    public const RESULT_CHOICES = [
        'authentic' => 'Authentic',
        'fake' => 'Fake',
        'inconclusive' => 'Inconclusive',
    ];
    public const PAYMENT_METHOD_CHOICES = [
        'cash' => 'Cash',
        'credit_card' => 'Credit Card',
        'transfer' => 'Bank Transfer',
        'promptpay' => 'PromptPay QR',
        'postpaid' => 'Corporate Postpaid',
    ];
    public const PAYMENT_STATUS_CHOICES = [
        'unpaid' => 'Unpaid',
        'paid' => 'Paid',
        'invoiced' => 'Invoiced (Postpaid)',
    ];
    public const SHIPPING_STATUS_CHOICES = [
        'not_applicable' => 'มารับเอง',
        'pending_return' => 'รอจัดส่งคืน',
        'ready_to_ship' => 'เตรียมจัดส่งแล้ว',
        'shipped' => 'จัดส่งแล้ว',
        'delivered' => 'ลูกค้ารับแล้ว',
    ];

    protected static string $table = 'jobs';

    protected static function fields(): array
    {
        return [
            'booking' => new OneToOneField(Booking::class, on_delete: ForeignKey::CASCADE, null: true, blank: true),
            'customer' => new ForeignKey(Customer::class, on_delete: ForeignKey::CASCADE),
            'category' => new CharField(max_length: 50),
            'brand' => new CharField(max_length: 100),
            'sub_category' => new CharField(max_length: 100, blank: true, null: true),
            'model' => new CharField(max_length: 100),
            'color' => new CharField(max_length: 50),
            'material' => new CharField(max_length: 100, blank: true, default: ''),
            'serial_number' => new CharField(max_length: 100, blank: true, null: true),
            'accessories' => new TextField(blank: true),
            'notes' => new TextField(blank: true, null: true),
            'expert_instruction' => new TextField(blank: true, null: true),
            'status' => new CharField(max_length: 20, choices: self::STATUS_CHOICES, default: 'pending'),
            'result' => new CharField(max_length: 20, choices: self::RESULT_CHOICES, blank: true, null: true),
            'queue_no' => new CharField(max_length: 20),
            'price_snapshot' => new JSONField(default: fn () => [], blank: true),
            'tag_code' => new CharField(max_length: 100, blank: true, default: ''),
            'result_recorded_by' => new ForeignKey(StaffUser::class, on_delete: ForeignKey::SET_NULL, null: true, blank: true, related_name: 'recorded_jobs'),
            'expert_source' => new CharField(max_length: 255, blank: true, default: ''),
            'service_package' => new CharField(max_length: 20, choices: ServicePackage::CHOICES, default: 'cert_90d'),
            'payment_method' => new CharField(max_length: 20, choices: self::PAYMENT_METHOD_CHOICES),
            'payment_status' => new CharField(max_length: 20, choices: self::PAYMENT_STATUS_CHOICES, default: 'unpaid'),
            'price' => new DecimalField(max_digits: 10, decimal_places: 2),
            'vat_amount' => new DecimalField(max_digits: 10, decimal_places: 2, default: '0', help_text: 'VAT 7% amount'),
            'express_service' => new BooleanField(default: false),
            'shipping_status' => new CharField(max_length: 20, choices: self::SHIPPING_STATUS_CHOICES, default: 'not_applicable'),
            'tracking_number' => new CharField(max_length: 100, blank: true, null: true),
            'cancel_reason' => new TextField(blank: true, null: true),
            'cancelled_by' => new ForeignKey(StaffUser::class, on_delete: ForeignKey::SET_NULL, null: true, blank: true, related_name: 'cancelled_jobs'),
            'cancelled_at' => new DateTimeField(null: true, blank: true),
            'cancel_approved_by' => new ForeignKey(StaffUser::class, on_delete: ForeignKey::SET_NULL, null: true, blank: true, related_name: 'approved_cancellations'),
            'created_at' => new DateTimeField(auto_now_add: true),
            'updated_at' => new DateTimeField(auto_now: true),
        ];
    }

    /**
     * Same as the Django Job.save(): whenever price is set, recompute VAT (price includes 7%)
     * and copy total / subtotal / VAT into this job's and its booking's price_snapshot.
     */
    public function save(?array $updateFields = null): static
    {
        if ($this->price !== null) {
            // The old code used Python floats: round(price - price / 1.07, 2).
            $price = (float) $this->price;
            $vat = self::pyRound($price - ($price / 1.07));
            $subtotal = self::pyRound($price - $vat);
            $values = [
                'total' => sprintf('%.2f', $price),
                'service_amount' => sprintf('%.2f', $price),
                'subtotal' => sprintf('%.2f', $subtotal),
                'vat_amount' => sprintf('%.2f', $vat),
            ];
            $this->price_snapshot = array_merge(is_array($this->price_snapshot) ? $this->price_snapshot : [], $values);
            $this->vat_amount = sprintf('%.2f', $vat);
            if ($updateFields !== null) {
                $updateFields = [...$updateFields, 'price_snapshot', 'vat_amount'];
            }
            $booking = $this->booking;
            if ($booking !== null) {
                $booking->price_snapshot = array_merge(is_array($booking->price_snapshot) ? $booking->price_snapshot : [], $values);
                $booking->save(['price_snapshot']);
            }
        }
        return parent::save($updateFields);
    }

    /** Python 3 round(float, 2): correctly rounded, ties to even on the binary value. */
    private static function pyRound(float $value): float
    {
        return (float) sprintf('%.2f', $value);
    }

    public function __toString(): string
    {
        return "Job #{$this->id} ({$this->queue_no}) - {$this->brand} {$this->model}";
    }
}
