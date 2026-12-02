<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use Core\Db\Fields\BooleanField;
use Core\Db\Fields\CharField;
use Core\Db\Fields\DateTimeField;
use Core\Db\Fields\DecimalField;
use Core\Db\Fields\EmailField;
use Core\Db\Model;

final class Author extends Model
{
    protected static string $table = 'test_authors';
    protected static array $ordering = ['name'];

    protected static function fields(): array
    {
        return [
            'name' => new CharField(max_length: 100),
            'email' => new EmailField(null: true, blank: true, unique: true),
            'active' => new BooleanField(default: true),
            'rating' => new DecimalField(max_digits: 5, decimal_places: 2, default: '0'),
            'created_at' => new DateTimeField(auto_now_add: true),
            'updated_at' => new DateTimeField(auto_now: true),
        ];
    }
}
