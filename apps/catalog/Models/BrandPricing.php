<?php

declare(strict_types=1);

namespace Apps\catalog\Models;

use Core\Db\Fields\CharField;
use Core\Db\Fields\DateTimeField;
use Core\Db\Fields\DecimalField;
use Core\Db\Model;

/**
 * Brand price matrix.
 *
 * @property int $id
 * @property string $category
 * @property ?string $tier
 * @property string $brand
 * @property string $base_price
 * @property string $price_5pct
 * @property string $price_15pct
 * @property string $partner_price
 * @property \DateTimeImmutable $created_at
 */
final class BrandPricing extends Model
{
    public const CATEGORY_CHOICES = [
        'Bag' => 'Bag',
        'Clothes' => 'Clothes',
        'Shoes' => 'Shoes',
        'Accessories' => 'Accessories',
        'Watch' => 'Watch',
    ];
    public const WATCH_TIERS = [
        'Masterpiece' => 'Masterpiece',
        'Luxury' => 'Luxury',
        'Premium' => 'Premium',
    ];

    protected static string $table = 'brand_pricing';
    protected static array $uniqueTogether = [['category', 'tier', 'brand']];

    protected static function fields(): array
    {
        return [
            'category' => new CharField(max_length: 20, choices: self::CATEGORY_CHOICES),
            'tier' => new CharField(max_length: 20, choices: self::WATCH_TIERS, null: true, blank: true),
            'brand' => new CharField(max_length: 100),
            'base_price' => new DecimalField(max_digits: 10, decimal_places: 2),
            'price_5pct' => new DecimalField(max_digits: 10, decimal_places: 2),
            'price_15pct' => new DecimalField(max_digits: 10, decimal_places: 2),
            'partner_price' => new DecimalField(max_digits: 10, decimal_places: 2),
            'created_at' => new DateTimeField(auto_now_add: true),
        ];
    }

    public function __toString(): string
    {
        $tier = $this->tier ? " ({$this->tier})" : '';
        return "{$this->brand} - {$this->category}{$tier}";
    }
}
