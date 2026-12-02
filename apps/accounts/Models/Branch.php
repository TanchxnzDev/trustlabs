<?php

declare(strict_types=1);

namespace Apps\accounts\Models;

use Core\Db\Fields\BooleanField;
use Core\Db\Fields\CharField;
use Core\Db\Fields\DateTimeField;
use Core\Db\Fields\TextField;
use Core\Db\Model;

/**
 * @property int $id
 * @property string $name
 * @property string $address
 * @property bool $is_active
 * @property \DateTimeImmutable $created_at
 */
final class Branch extends Model
{
    protected static string $table = 'branches';

    protected static function fields(): array
    {
        return [
            'name' => new CharField(max_length: 100),
            'address' => new TextField(blank: true),
            'is_active' => new BooleanField(default: true),
            'created_at' => new DateTimeField(auto_now_add: true),
        ];
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
