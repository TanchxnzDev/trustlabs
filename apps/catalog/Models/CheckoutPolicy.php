<?php

declare(strict_types=1);

namespace Apps\catalog\Models;

use Core\Db\Fields\BooleanField;
use Core\Db\Fields\DateTimeField;
use Core\Db\Fields\DecimalField;
use Core\Db\Model;

/**
 * Single row (pk=1). Payments are refused until "approved" is set by an admin.
 *
 * @property int $id
 * @property bool $approved
 * @property bool $prices_include_vat
 * @property bool $shipping_taxable
 * @property string $shipping_fee
 * @property \DateTimeImmutable $updated_at
 */
final class CheckoutPolicy extends Model
{
    protected static string $table = 'api_checkoutpolicy';

    protected static function fields(): array
    {
        return [
            'approved' => new BooleanField(default: false),
            'prices_include_vat' => new BooleanField(default: true),
            'shipping_taxable' => new BooleanField(default: true),
            'shipping_fee' => new DecimalField(max_digits: 8, decimal_places: 2, default: '0'),
            'updated_at' => new DateTimeField(auto_now: true),
        ];
    }
}
