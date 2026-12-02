<?php

declare(strict_types=1);

namespace Apps\customers\Models;

use Core\Db\Fields\CharField;
use Core\Db\Fields\DateTimeField;
use Core\Db\Fields\DecimalField;
use Core\Db\Fields\ForeignKey;
use Core\Db\Fields\ImageField;
use Core\Db\Fields\TextField;
use Core\Db\Model;

/**
 * @property int $id
 * @property int $customer_id
 * @property Customer $customer
 * @property string $amount
 * @property string $payment_method
 * @property string $status
 * @property string $evidence
 * @property ?string $slip_photo
 * @property \DateTimeImmutable $created_at
 * @property ?\DateTimeImmutable $approved_at
 */
final class TopupRequest extends Model
{
    public const STATUS_CHOICES = [
        'pending' => 'Pending Approval',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
    ];

    protected static string $table = 'topup_requests';

    protected static function fields(): array
    {
        return [
            'customer' => new ForeignKey(Customer::class, on_delete: ForeignKey::CASCADE, related_name: 'topup_requests'),
            'amount' => new DecimalField(max_digits: 12, decimal_places: 2),
            'payment_method' => new CharField(max_length: 50, default: 'promptpay'),
            'status' => new CharField(max_length: 15, choices: self::STATUS_CHOICES, default: 'pending'),
            'evidence' => new TextField(blank: true, default: ''),
            'slip_photo' => new ImageField(upload_to: 'slips/', blank: true, null: true),
            'created_at' => new DateTimeField(auto_now_add: true),
            'approved_at' => new DateTimeField(blank: true, null: true),
        ];
    }
}
