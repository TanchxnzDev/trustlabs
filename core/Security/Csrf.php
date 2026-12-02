<?php

declare(strict_types=1);

namespace Core\Security;

use Core\Session\Session;

/** CSRF token store (django.middleware.csrf get_token / rotate_token). */
final class Csrf
{
    public const SESSION_KEY = '_csrf_token';
    public const FIELD = 'csrfmiddlewaretoken';
    public const HEADER = 'X-CSRFToken';

    public static function token(Session $session): string
    {
        $token = $session->get(self::SESSION_KEY);
        if (!is_string($token) || strlen($token) !== 64) {
            $token = bin2hex(random_bytes(32));
            $session->set(self::SESSION_KEY, $token);
        }
        return $token;
    }

    public static function rotate(Session $session): string
    {
        $session->forget(self::SESSION_KEY);
        return self::token($session);
    }

    public static function matches(Session $session, ?string $candidate): bool
    {
        $expected = $session->get(self::SESSION_KEY);
        return is_string($expected) && is_string($candidate) && $candidate !== '' && hash_equals($expected, $candidate);
    }
}
