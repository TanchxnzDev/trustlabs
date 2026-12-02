<?php

declare(strict_types=1);

namespace Apps\catalog\Models;

use Core\Db\Fields\BooleanField;
use Core\Db\Fields\CharField;
use Core\Db\Fields\PositiveIntegerField;
use Core\Db\Model;

/**
 * cert_15d / cert_90d / photo_review. Primary key is the code.
 *
 * @property string $code
 * @property string $name
 * @property int $validity_days
 * @property int $sort_order
 * @property bool $enabled
 */
final class ServicePackage extends Model
{
    public const CHOICES = [
        'cert_15d' => 'ตรวจสอบ + ใบรับรอง 15 วัน',
        'cert_90d' => 'ตรวจสอบ + ใบรับรอง 90 วัน',
        'photo_review' => 'ตรวจสอบผ่านรูปภาพ (Photo Review)',
    ];

    protected static string $table = 'api_servicepackage';
    protected static array $ordering = ['sort_order'];

    protected static function fields(): array
    {
        return [
            'code' => new CharField(max_length: 20, primary_key: true, choices: self::CHOICES),
            'name' => new CharField(max_length: 100),
            'validity_days' => new PositiveIntegerField(default: 0),
            'sort_order' => new PositiveIntegerField(default: 0),
            'enabled' => new BooleanField(default: true),
        ];
    }
}
