<?php

declare(strict_types=1);

namespace Apps\certificates\Models;

use Core\Db\Fields\CharField;
use Core\Db\Fields\DateTimeField;
use Core\Db\Fields\ForeignKey;
use Core\Db\Model;

/**
 * @property int $id
 * @property int $certificate_id
 * @property Certificate $certificate
 * @property string $method
 * @property string $recipient
 * @property \DateTimeImmutable $sent_at
 */
final class CertificateSendLog extends Model
{
    public const SEND_METHOD = [
        'email' => 'Email',
        'line' => 'LINE OA',
    ];

    protected static string $table = 'certificate_send_logs';

    protected static function fields(): array
    {
        return [
            'certificate' => new ForeignKey(Certificate::class, on_delete: ForeignKey::CASCADE, related_name: 'send_logs'),
            'method' => new CharField(max_length: 10, choices: self::SEND_METHOD),
            'recipient' => new CharField(max_length: 255),
            'sent_at' => new DateTimeField(auto_now_add: true),
        ];
    }
}
