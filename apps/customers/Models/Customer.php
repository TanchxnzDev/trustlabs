<?php

declare(strict_types=1);

namespace Apps\customers\Models;

use Apps\accounts\Models\StaffUser;
use Apps\catalog\Models\MembershipLevel;
use Core\Db\Fields\BooleanField;
use Core\Db\Fields\CharField;
use Core\Db\Fields\DateTimeField;
use Core\Db\Fields\DecimalField;
use Core\Db\Fields\EmailField;
use Core\Db\Fields\ForeignKey;
use Core\Db\Fields\OneToOneField;
use Core\Db\Fields\TextField;
use Core\Db\Model;

/**
 * @property int $id
 * @property ?int $user_id
 * @property ?StaffUser $user
 * @property string $full_name
 * @property string $phone_number
 * @property ?string $line_id
 * @property ?string $email
 * @property ?int $membership_level_id
 * @property ?MembershipLevel $membership_level
 * @property string $credit_balance
 * @property string $account_type
 * @property bool $postpaid_enabled
 * @property string $credit_limit
 * @property ?string $note
 * @property \DateTimeImmutable $created_at
 */
final class Customer extends Model
{
    public const ACCOUNT_TYPE_CHOICES = [
        'standard' => 'Standard',
        'corporate' => 'Corporate',
    ];

    protected static string $table = 'customers';

    protected static function fields(): array
    {
        return [
            'user' => new OneToOneField(StaffUser::class, on_delete: ForeignKey::CASCADE, null: true, blank: true, related_name: 'customer_profile'),
            'full_name' => new CharField(max_length: 255),
            'phone_number' => new CharField(max_length: 20, unique: true),
            'line_id' => new CharField(max_length: 100, blank: true, null: true),
            'email' => new EmailField(blank: true, null: true),
            'membership_level' => new ForeignKey(MembershipLevel::class, on_delete: ForeignKey::SET_NULL, null: true),
            'credit_balance' => new DecimalField(max_digits: 12, decimal_places: 2, default: '0'),
            'account_type' => new CharField(max_length: 20, choices: self::ACCOUNT_TYPE_CHOICES, default: 'standard'),
            'postpaid_enabled' => new BooleanField(default: false, help_text: 'Allow corporate postpaid (inspect-now, pay-later)'),
            'credit_limit' => new DecimalField(max_digits: 12, decimal_places: 2, default: '0', help_text: 'Maximum outstanding postpaid balance'),
            'note' => new TextField(blank: true, null: true),
            'created_at' => new DateTimeField(auto_now_add: true),
        ];
    }

    public function __toString(): string
    {
        return "{$this->full_name} ({$this->phone_number})";
    }
}
