<?php

declare(strict_types=1);

namespace Core\Http;

use RuntimeException;

/** Http404 / PermissionDenied / BadRequest equivalents. */
class HttpException extends RuntimeException
{
    public function __construct(
        public readonly int $status,
        string $message = '',
        public readonly array $payload = [],
    ) {
        parent::__construct($message !== '' ? $message : self::defaultMessage($status), $status);
    }

    public static function notFound(string $message = 'ไม่พบข้อมูล'): self
    {
        return new self(404, $message);
    }

    public static function forbidden(string $message = 'ไม่มีสิทธิ์เข้าถึง'): self
    {
        return new self(403, $message);
    }

    public static function badRequest(string $message, array $payload = []): self
    {
        return new self(400, $message, $payload);
    }

    public static function defaultMessage(int $status): string
    {
        return match ($status) {
            400 => 'คำขอไม่ถูกต้อง',
            401 => 'กรุณาเข้าสู่ระบบ',
            403 => 'ไม่มีสิทธิ์เข้าถึง',
            404 => 'ไม่พบหน้าที่ต้องการ',
            405 => 'ไม่รองรับวิธีการเรียกนี้',
            419 => 'เซสชันหมดอายุ กรุณาโหลดหน้าใหม่',
            default => 'เกิดข้อผิดพลาดในระบบ',
        };
    }
}
