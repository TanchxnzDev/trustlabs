<?php

declare(strict_types=1);

namespace Core\Security;

use Core\Forms\ValidationError;

/**
 * django.core.signing dumps()/loads(): a tamper-proof, time-stamped token for a JSON value.
 * Format: base64url(json) . ":" . base36(timestamp) . ":" . base64url(hmac-sha256)
 */
final class Signer
{
    public static function dumps(mixed $value, string $salt): string
    {
        $payload = self::b64(json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR));
        $body = $payload . ':' . base_convert((string) time(), 10, 36);
        return $body . ':' . self::sign($body, $salt);
    }

    /**
     * @throws BadSignature when the token is invalid, tampered with or older than $maxAge seconds
     */
    public static function loads(?string $token, string $salt, ?int $maxAge = null): mixed
    {
        if (!is_string($token) || substr_count($token, ':') !== 2) {
            throw new BadSignature();
        }
        [$payload, $ts, $sig] = explode(':', $token);
        if (!hash_equals(self::sign("{$payload}:{$ts}", $salt), $sig)) {
            throw new BadSignature();
        }
        if ($maxAge !== null && time() - (int) base_convert($ts, 36, 10) > $maxAge) {
            throw new BadSignature('expired');
        }
        $json = base64_decode(strtr($payload, '-_', '+/'), true);
        try {
            return json_decode((string) $json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new BadSignature();
        }
    }

    private static function sign(string $value, string $salt): string
    {
        $key = hash('sha256', 'core.signing' . $salt . 'signer' . settings('SECRET_KEY'), true);
        return self::b64(hash_hmac('sha256', $value, $key, true));
    }

    private static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }
}
