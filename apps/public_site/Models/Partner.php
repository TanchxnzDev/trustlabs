<?php

declare(strict_types=1);

namespace Apps\public_site\Models;

use Core\Db\Fields\CharField;
use Core\Db\Fields\DateTimeField;
use Core\Db\Fields\EmailField;
use Core\Db\Fields\TextField;
use Core\Db\Model;

/**
 * Partner program application.
 *
 * @property int $id
 * @property string $business_name
 * @property string $contact_name
 * @property string $email
 * @property string $phone
 * @property string $message
 * @property string $status
 * @property \DateTimeImmutable $created_at
 */
final class Partner extends Model
{
    protected static string $table = 'partners';

    protected static function fields(): array
    {
        return [
            'business_name' => new CharField(max_length: 255),
            'contact_name' => new CharField(max_length: 255),
            'email' => new EmailField(),
            'phone' => new CharField(max_length: 50),
            'message' => new TextField(blank: true),
            'status' => new CharField(max_length: 20, default: 'pending'),
            'created_at' => new DateTimeField(auto_now_add: true),
        ];
    }
}
