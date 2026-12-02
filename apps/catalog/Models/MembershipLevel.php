<?php

declare(strict_types=1);

namespace Apps\catalog\Models;

use Core\Db\Fields\CharField;
use Core\Db\Fields\DecimalField;
use Core\Db\Fields\TextField;
use Core\Db\Model;

/**
 * Silver / Platinum / Gold / Partner.
 *
 * @property int $id
 * @property string $level_name
 * @property string $level_type
 * @property string $entry_requirement
 * @property ?string $discount_pct
 * @property string $certificate_price
 * @property ?string $general_benefits
 * @property ?string $priority_service
 * @property ?string $validity_period
 */
final class MembershipLevel extends Model
{
    protected static string $table = 'membership_levels';

    protected static function fields(): array
    {
        return [
            'level_name' => new CharField(max_length: 50, unique: true),
            'level_type' => new CharField(max_length: 50),
            'entry_requirement' => new TextField(),
            'discount_pct' => new DecimalField(max_digits: 5, decimal_places: 2, null: true, blank: true),
            'certificate_price' => new DecimalField(max_digits: 10, decimal_places: 2),
            'general_benefits' => new TextField(null: true, blank: true),
            'priority_service' => new TextField(null: true, blank: true),
            'validity_period' => new CharField(max_length: 50, null: true, blank: true),
        ];
    }

    public function __toString(): string
    {
        return $this->level_name;
    }
}
