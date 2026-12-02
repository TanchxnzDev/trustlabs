<?php

declare(strict_types=1);

namespace Apps\certificates\Models;

use Apps\jobs\Models\Job;
use Core\Db\Fields\CharField;
use Core\Db\Fields\DateTimeField;
use Core\Db\Fields\ForeignKey;
use Core\Db\Fields\JSONField;
use Core\Db\Fields\OneToOneField;
use Core\Db\Fields\PositiveIntegerField;
use Core\Db\Fields\TextField;
use Core\Db\Model;

/**
 * @property int $id
 * @property int $job_id
 * @property Job $job
 * @property ?\DateTimeImmutable $expires_at
 * @property ?int $validity_days
 * @property ?string $cert_code e.g. TL-N955-HAJW
 * @property string $cert_status
 * @property ?string $revoke_reason
 * @property ?\DateTimeImmutable $expired_at
 * @property array $selected_photos photo ids shown on the certificate
 * @property \DateTimeImmutable $created_at
 * @property \DateTimeImmutable $updated_at
 */
final class Certificate extends Model
{
    public const STATUS_CHOICES = [
        'authentic' => 'Authentic',
        'revoked' => 'Revoked',
        'expired' => 'Expired',
    ];

    protected static string $table = 'certificates';

    protected static function fields(): array
    {
        return [
            'job' => new OneToOneField(Job::class, on_delete: ForeignKey::CASCADE, related_name: 'certificate'),
            'expires_at' => new DateTimeField(null: true, blank: true),
            'validity_days' => new PositiveIntegerField(null: true, blank: true),
            'cert_code' => new CharField(max_length: 50, unique: true, blank: true, null: true, help_text: 'Human-readable certificate reference e.g. TL-N955-HAJW'),
            'cert_status' => new CharField(max_length: 20, choices: self::STATUS_CHOICES, default: 'authentic'),
            'revoke_reason' => new TextField(blank: true, null: true),
            'expired_at' => new DateTimeField(null: true, blank: true),
            'selected_photos' => new JSONField(default: fn () => [], blank: true, help_text: 'List of selected photo IDs for display on certificate'),
            'created_at' => new DateTimeField(auto_now_add: true),
            'updated_at' => new DateTimeField(auto_now: true),
        ];
    }

    public function __toString(): string
    {
        return 'Certificate ' . ($this->cert_code ?: $this->id) . " for Job #{$this->job_id} - " . strtoupper($this->cert_status);
    }
}
