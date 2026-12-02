<?php

declare(strict_types=1);

namespace Core\Db\Fields;

/** CHAR(36) holding a UUID string. Use default: [UUIDField::class, 'uuid4'] for random ids. */
class UUIDField extends Field
{
    public function dbType(): string
    {
        return 'CHAR(36)';
    }

    public function toPhp(mixed $value): mixed
    {
        return $value === null || $value === '' ? null : strtolower((string) $value);
    }

    public static function uuid4(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }
}
