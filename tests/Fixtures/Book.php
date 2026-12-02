<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use Core\Db\Fields\DateField;
use Core\Db\Fields\DateTimeField;
use Core\Db\Fields\DecimalField;
use Core\Db\Fields\ForeignKey;
use Core\Db\Fields\IntegerField;
use Core\Db\Fields\JSONField;
use Core\Db\Fields\CharField;
use Core\Db\Fields\UUIDField;
use Core\Db\Model;

final class Book extends Model
{
    protected static string $table = 'test_books';
    protected static array $checks = ['test_books_price_nonnegative' => '`price` >= 0'];

    protected static function fields(): array
    {
        return [
            'author' => new ForeignKey(Author::class, on_delete: ForeignKey::CASCADE, related_name: 'books'),
            'editor' => new ForeignKey(Author::class, on_delete: ForeignKey::SET_NULL, null: true, blank: true),
            'title' => new CharField(max_length: 200),
            'status' => new CharField(max_length: 20, default: 'draft', choices: ['draft' => 'ร่าง', 'published' => 'เผยแพร่']),
            'price' => new DecimalField(max_digits: 10, decimal_places: 2, default: '0'),
            'pages' => new IntegerField(null: true),
            'published' => new DateField(null: true),
            'sold_at' => new DateTimeField(null: true),
            'meta' => new JSONField(default: fn () => []),
            'request_key' => new UUIDField(null: true, unique: true),
        ];
    }
}
