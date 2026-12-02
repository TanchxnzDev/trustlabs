<?php

declare(strict_types=1);

namespace Apps\catalog\Models;

use Core\Db\Fields\BooleanField;
use Core\Db\Fields\CharField;
use Core\Db\Fields\DateTimeField;
use Core\Db\Fields\DecimalField;
use Core\Db\Fields\IntegerField;
use Core\Db\Model;
use Core\Support\Decimal;

/**
 * @property int $id
 * @property string $code
 * @property string $description
 * @property string $discount_type
 * @property string $discount_value
 * @property string $min_spend
 * @property ?string $max_discount
 * @property ?\DateTimeImmutable $valid_from
 * @property ?\DateTimeImmutable $valid_to
 * @property ?int $usage_limit
 * @property int $used_count
 * @property bool $is_active
 * @property \DateTimeImmutable $created_at
 * @property \DateTimeImmutable $updated_at
 */
final class PromoCode extends Model
{
    public const DISCOUNT_TYPE_CHOICES = [
        'fixed' => 'Fixed Amount (THB)',
        'percentage' => 'Percentage (%)',
    ];

    protected static string $table = 'promo_codes';
    protected static array $ordering = ['-created_at'];

    protected static function fields(): array
    {
        return [
            'code' => new CharField(max_length: 50, unique: true, db_index: true),
            'description' => new CharField(max_length: 255, blank: true, default: ''),
            'discount_type' => new CharField(max_length: 20, choices: self::DISCOUNT_TYPE_CHOICES, default: 'fixed'),
            'discount_value' => new DecimalField(max_digits: 10, decimal_places: 2),
            'min_spend' => new DecimalField(max_digits: 10, decimal_places: 2, default: '0'),
            'max_discount' => new DecimalField(max_digits: 10, decimal_places: 2, null: true, blank: true),
            'valid_from' => new DateTimeField(null: true, blank: true),
            'valid_to' => new DateTimeField(null: true, blank: true),
            'usage_limit' => new IntegerField(null: true, blank: true),
            'used_count' => new IntegerField(default: 0),
            'is_active' => new BooleanField(default: true),
            'created_at' => new DateTimeField(auto_now_add: true),
            'updated_at' => new DateTimeField(auto_now: true),
        ];
    }

    /** Same rules as the Django model's calculate_discount(). */
    public function calculateDiscount(string $originalPrice): string
    {
        if (!$this->is_active) {
            return '0.00';
        }
        if (!Decimal::isZero($this->min_spend) && Decimal::cmp($originalPrice, $this->min_spend) < 0) {
            return '0.00';
        }
        if ($this->discount_type === 'fixed') {
            $discount = Decimal::min($this->discount_value, $originalPrice);
        } elseif ($this->discount_type === 'percentage') {
            $discount = Decimal::div(Decimal::mul($originalPrice, $this->discount_value, 10), '100', 10);
            if ($this->max_discount !== null && !Decimal::isZero($this->max_discount) && Decimal::cmp($discount, $this->max_discount) > 0) {
                $discount = $this->max_discount;
            }
        } else {
            $discount = '0';
        }
        // Python round(Decimal, 2) uses ROUND_HALF_EVEN.
        return Decimal::roundHalfEven($discount, 2);
    }

    public function __toString(): string
    {
        return "{$this->code} ({$this->display('discount_type')} - {$this->discount_value})";
    }
}
