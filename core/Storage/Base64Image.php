<?php

declare(strict_types=1);

namespace Core\Storage;

use Core\Forms\ValidationError;

/**
 * Base64 image uploads ("data:image/jpeg;base64,..."), like the old Base64ImageField + image_data():
 * size limit, real image check, stored as <upload_to>/<uuid>.<ext> under MEDIA_ROOT.
 */
final class Base64Image
{
    /** workflows.image_data(): basic checks before decoding. */
    public static function check(mixed $value): string
    {
        if (!is_string($value) || strlen($value) > 12 * 1024 * 1024) {
            throw new ValidationError('ภาพต้องมีขนาดไม่เกิน 8 MB');
        }
        self::decode($value);
        return $value;
    }

    /** @return array{bytes:string, ext:string} */
    public static function decode(string $value): array
    {
        if (!preg_match('#^data:image/([a-zA-Z0-9.+-]+);base64,(.*)$#s', $value, $m)) {
            throw new ValidationError('ไฟล์รูปภาพไม่ถูกต้องหรือเสียหาย (Invalid or corrupted image)');
        }
        $bytes = base64_decode($m[2], true);
        if ($bytes === false || $bytes === '') {
            throw new ValidationError('Invalid base64 image data');
        }
        $info = @getimagesizefromstring($bytes);
        if ($info === false || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)
            || @imagecreatefromstring($bytes) === false) {
            throw new ValidationError('ไฟล์รูปภาพไม่ถูกต้องหรือเสียหาย (Invalid or corrupted image)');
        }
        // Django named the file after the MIME subtype given by the browser (jpeg, png, webp).
        return ['bytes' => $bytes, 'ext' => strtolower($m[1])];
    }

    /** Save and return the path relative to MEDIA_ROOT. */
    public static function store(string $value, string $uploadDir): string
    {
        ['bytes' => $bytes, 'ext' => $ext] = self::decode($value);
        $name = \Core\Db\Fields\UUIDField::uuid4() . '.' . $ext;
        $relative = trim($uploadDir, '/') . '/' . $name;
        $full = rtrim((string) settings('MEDIA_ROOT'), '/\\') . '/' . $relative;
        if (!is_dir(dirname($full)) && !mkdir(dirname($full), 0775, true) && !is_dir(dirname($full))) {
            throw new \RuntimeException('Cannot create media directory');
        }
        file_put_contents($full, $bytes);
        return $relative;
    }
}
