<?php

declare(strict_types=1);

namespace Apps\public_site\Models;

use Core\Db\Fields\CharField;
use Core\Db\Fields\DateTimeField;
use Core\Db\Fields\EmailField;
use Core\Db\Fields\TextField;
use Core\Db\Model;

/**
 * Contact form submission.
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $phone
 * @property string $message
 * @property string $status
 * @property \DateTimeImmutable $created_at
 */
final class Contact extends Model
{
    protected static string $table = 'contacts';

    protected static function fields(): array
    {
        return [
            'name' => new CharField(max_length: 255),
            'email' => new EmailField(),
            'phone' => new CharField(max_length: 50, blank: true),
            'message' => new TextField(),
            'status' => new CharField(max_length: 20, default: 'unread'),
            'created_at' => new DateTimeField(auto_now_add: true),
        ];
    }
}
