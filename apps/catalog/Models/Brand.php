<?php

declare(strict_types=1);

namespace Apps\catalog\Models;

use Core\Db\Fields\CharField;
use Core\Db\Fields\DateTimeField;
use Core\Db\Model;

/**
 * @property int $id
 * @property string $brand_name
 * @property \DateTimeImmutable $created_at
 */
final class Brand extends Model
{
    protected static string $table = 'brands';

    protected static function fields(): array
    {
        return [
            'brand_name' => new CharField(max_length: 100, unique: true),
            'created_at' => new DateTimeField(auto_now_add: true),
        ];
    }

    public function __toString(): string
    {
        return $this->brand_name;
    }
}
