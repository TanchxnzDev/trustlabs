<?php

declare(strict_types=1);

namespace Apps\customers\Models;

use Apps\accounts\Models\StaffUser;
use Core\Db\Fields\CharField;
use Core\Db\Fields\DateTimeField;
use Core\Db\Fields\DecimalField;
use Core\Db\Fields\ForeignKey;
use Core\Db\Fields\TextField;
use Core\Db\Model;

/**
 * Credit ledger line. "reference" is unique so the same payment cannot be counted twice.
 *
 * @property int $id
 * @property int $customer_id
 * @property Customer $customer
 * @property string $amount
 * @property string $balance_after
 * @property string $reference
 * @property string $reason
 * @property int $actor_id
 * @property StaffUser $actor
 * @property \DateTimeImmutable $created_at
 */
final class CreditEntry extends Model
{
    protected static string $table = 'api_creditentry';

    protected static function fields(): array
    {
        return [
            'customer' => new ForeignKey(Customer::class, on_delete: ForeignKey::PROTECT, related_name: 'credit_entries'),
            'amount' => new DecimalField(max_digits: 12, decimal_places: 2),
            'balance_after' => new DecimalField(max_digits: 12, decimal_places: 2),
            'reference' => new CharField(max_length: 120, unique: true),
            'reason' => new TextField(),
            'actor' => new ForeignKey(StaffUser::class, on_delete: ForeignKey::PROTECT),
            'created_at' => new DateTimeField(auto_now_add: true),
        ];
    }
}
