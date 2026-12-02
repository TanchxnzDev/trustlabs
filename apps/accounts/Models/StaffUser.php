<?php

declare(strict_types=1);

namespace Apps\accounts\Models;

use Core\Db\Fields\BooleanField;
use Core\Db\Fields\CharField;
use Core\Db\Fields\DateTimeField;
use Core\Db\Fields\EmailField;
use Core\Db\Fields\ForeignKey;
use Core\Db\Model;

/**
 * Staff and customer login accounts (Django AbstractUser + TrustLab fields), table staff_users.
 *
 * @property int $id
 * @property string $password
 * @property ?\DateTimeImmutable $last_login
 * @property bool $is_superuser
 * @property string $username
 * @property string $first_name
 * @property string $last_name
 * @property string $email
 * @property bool $is_staff
 * @property bool $is_active
 * @property \DateTimeImmutable $date_joined
 * @property string $role
 * @property ?int $branch_id
 * @property ?Branch $branch
 * @property string $full_name
 * @property ?string $phone
 * @property ?string $line_user_id
 */
final class StaffUser extends Model
{
    public const ROLE_CHOICES = [
        'admin' => 'Administrator',
        'manager' => 'Manager',
        'expert' => 'Expert Specialist',
        'front' => 'Front Desk Staff',
        'customer' => 'Customer',
    ];

    protected static string $table = 'staff_users';

    protected static function fields(): array
    {
        return [
            // django.contrib.auth AbstractUser
            'password' => new CharField(max_length: 128),
            'last_login' => new DateTimeField(null: true, blank: true),
            'is_superuser' => new BooleanField(default: false),
            'username' => new CharField(max_length: 150, unique: true),
            'first_name' => new CharField(max_length: 150, blank: true),
            'last_name' => new CharField(max_length: 150, blank: true),
            'email' => new EmailField(blank: true),
            'is_staff' => new BooleanField(default: false),
            'is_active' => new BooleanField(default: true),
            'date_joined' => new DateTimeField(default: fn () => now()),
            // TrustLab
            'role' => new CharField(max_length: 15, choices: self::ROLE_CHOICES, default: 'front'),
            'branch' => new ForeignKey(Branch::class, on_delete: ForeignKey::SET_NULL, null: true, blank: true),
            'full_name' => new CharField(max_length: 100, blank: true),
            'phone' => new CharField(max_length: 20, blank: true, null: true),
            'line_user_id' => new CharField(max_length: 100, blank: true, null: true, unique: true),
        ];
    }

    public function displayName(): string
    {
        return $this->full_name !== '' ? $this->full_name : $this->username;
    }

    public function isStaffRole(): bool
    {
        return $this->is_superuser || in_array($this->role, ['admin', 'manager', 'expert', 'front'], true);
    }

    public function hasRole(string ...$roles): bool
    {
        return $this->is_superuser || in_array($this->role, $roles, true);
    }

    public function __toString(): string
    {
        return $this->username;
    }
}
