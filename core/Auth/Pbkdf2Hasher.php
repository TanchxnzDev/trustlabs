<?php

declare(strict_types=1);

namespace Core\Auth;

/**
 * Django-compatible PBKDF2 password hasher.
 * Format: pbkdf2_sha256$<iterations>$<salt>$<base64 hash>
 * Existing staff passwords imported from Django keep working.
 */
final class Pbkdf2Hasher
{
    public const ALGORITHM = 'pbkdf2_sha256';
    public const UNUSABLE_PREFIX = '!';

    public function __construct(private readonly int $iterations = 1_000_000)
    {
    }

    public function make(string $password, ?string $salt = null): string
    {
        $salt ??= self::salt();
        if (str_contains($salt, '$')) {
            throw new \InvalidArgumentException('Salt must not contain $');
        }
        $hash = base64_encode(hash_pbkdf2('sha256', $password, $salt, $this->iterations, 32, true));
        return sprintf('%s$%d$%s$%s', self::ALGORITHM, $this->iterations, $salt, $hash);
    }

    public function verify(string $password, ?string $encoded): bool
    {
        $parts = self::decode($encoded);
        if ($parts === null) {
            return false;
        }
        [$iterations, $salt, $hash] = $parts;
        $computed = base64_encode(hash_pbkdf2('sha256', $password, $salt, $iterations, 32, true));
        return hash_equals($hash, $computed);
    }

    /** True when the stored hash uses fewer iterations than today's setting. */
    public function needsRehash(?string $encoded): bool
    {
        $parts = self::decode($encoded);
        return $parts === null || $parts[0] !== $this->iterations;
    }

    public static function isUsable(?string $encoded): bool
    {
        return $encoded !== null && $encoded !== '' && !str_starts_with($encoded, self::UNUSABLE_PREFIX);
    }

    public static function unusable(): string
    {
        return self::UNUSABLE_PREFIX . bin2hex(random_bytes(20));
    }

    /** @return array{0:int,1:string,2:string}|null */
    private static function decode(?string $encoded): ?array
    {
        if (!self::isUsable($encoded)) {
            return null;
        }
        $parts = explode('$', (string) $encoded, 4);
        if (count($parts) !== 4 || $parts[0] !== self::ALGORITHM || !ctype_digit($parts[1])) {
            return null;
        }
        return [(int) $parts[1], $parts[2], $parts[3]];
    }

    private static function salt(): string
    {
        $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        $out = '';
        for ($i = 0; $i < 22; $i++) {
            $out .= $chars[random_int(0, strlen($chars) - 1)];
        }
        return $out;
    }
}
