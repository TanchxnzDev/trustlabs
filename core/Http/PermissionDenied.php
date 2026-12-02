<?php

declare(strict_types=1);

namespace Core\Http;

/** DRF PermissionDenied (403), or NotAuthenticated (401) for anonymous users. */
final class PermissionDenied
{
    public static function for(?object $user, string $message = 'ไม่มีสิทธิ์เข้าถึง'): HttpException
    {
        return $user === null ? new HttpException(401) : HttpException::forbidden($message);
    }
}
