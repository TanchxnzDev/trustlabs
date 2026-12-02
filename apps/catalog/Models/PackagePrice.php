<?php

declare(strict_types=1);

namespace Apps\catalog\Models;

use Core\Db\Fields\CharField;
use Core\Db\Fields\DecimalField;
use Core\Db\Fields\ForeignKey;
use Core\Db\Model;

/**
 * Price per package / category / brand / member tier.
 *
 * @property int $id
 * @property string $package_id
 * @property ServicePackage $package
 * @property string $category
 * @property string $brand
 * @property string $member_tier
 * @property string $amount
 */
final class PackagePrice extends Model
{
    protected static string $table = 'api_packageprice';
    protected static array $uniqueTogether = [['package', 'category', 'brand', 'member_tier']];
    protected static array $checks = ['package_rate_nonnegative' => '`amount` >= 0'];

    protected static function fields(): array
    {
        return [
            'package' => new ForeignKey(ServicePackage::class, on_delete: ForeignKey::PROTECT),
            'category' => new CharField(max_length: 20),
            'brand' => new CharField(max_length: 100),
            'member_tier' => new CharField(max_length: 50, default: 'general'),
            'amount' => new DecimalField(max_digits: 10, decimal_places: 2),
        ];
    }
}
