<?php

declare(strict_types=1);

namespace Apps\catalog\Models;

use Core\Db\Fields\CharField;
use Core\Db\Fields\TextField;
use Core\Db\Model;

/**
 * @property int $id
 * @property string $service_name
 * @property ?string $service_name_th
 * @property string $description
 * @property string $price_note
 */
final class ServiceType extends Model
{
    protected static string $table = 'service_types';

    protected static function fields(): array
    {
        return [
            'service_name' => new CharField(max_length: 100, unique: true),
            'service_name_th' => new CharField(max_length: 100, blank: true, null: true),
            'description' => new TextField(),
            'price_note' => new TextField(),
        ];
    }

    public function __toString(): string
    {
        return $this->service_name;
    }
}
