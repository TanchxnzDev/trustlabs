<?php

declare(strict_types=1);

namespace Apps\certificates\Pdf;

final class PhotoData
{
    public function __construct(
        public readonly int $id,
        public readonly string $type,
        public readonly ?string $path,
    ) {
    }
}
