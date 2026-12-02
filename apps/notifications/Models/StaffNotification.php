<?php

declare(strict_types=1);

namespace Apps\notifications\Models;

use Core\Db\Fields\CharField;
use Core\Db\Fields\DateTimeField;
use Core\Db\Fields\JSONField;
use Core\Db\Model;

/**
 * Pending staff notification; one row per (event_key, channel).
 *
 * @property int $id
 * @property string $event_key
 * @property string $channel
 * @property string $event_type
 * @property array $payload
 * @property string $status
 * @property \DateTimeImmutable $created_at
 */
final class StaffNotification extends Model
{
    public const CHANNEL_CHOICES = [
        'line' => 'LINE',
        'wechat' => 'WeChat',
    ];

    protected static string $table = 'api_staffnotification';
    protected static array $uniqueTogether = [['event_key', 'channel']];

    protected static function fields(): array
    {
        return [
            'event_key' => new CharField(max_length: 160),
            'channel' => new CharField(max_length: 20, choices: self::CHANNEL_CHOICES),
            'event_type' => new CharField(max_length: 40),
            'payload' => new JSONField(default: fn () => []),
            'status' => new CharField(max_length: 32, default: 'awaiting_configuration'),
            'created_at' => new DateTimeField(auto_now_add: true),
        ];
    }
}
