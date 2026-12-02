<?php

declare(strict_types=1);

namespace Core\Db\Fields;

/**
 * Path of a stored file relative to MEDIA_ROOT, e.g. "booking_photos/2026/11/13/a.jpg".
 * upload_to may contain the tokens %Y %m %d, like Django.
 */
class FileField extends CharField
{
    protected const EXTRA_OPTIONS = ['max_length', 'upload_to'];
    public int $maxLength = 100;
    public string $uploadTo = '';

    public function uploadDirectory(): string
    {
        $now = localtime_of(now());
        return trim(strtr($this->uploadTo, [
            '%Y' => $now->format('Y'),
            '%m' => $now->format('m'),
            '%d' => $now->format('d'),
        ]), '/');
    }
}
