<?php

declare(strict_types=1);

namespace Core\Http;

/** Serves uploaded files from MEDIA_ROOT (storage/media is outside the web root). */
final class MediaController
{
    public function serve(Request $request, string $path): Response
    {
        $root = realpath((string) settings('MEDIA_ROOT'));
        $full = $root !== false ? realpath($root . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path)) : false;
        if ($root === false || $full === false || !str_starts_with($full, $root . DIRECTORY_SEPARATOR) || !is_file($full)) {
            throw HttpException::notFound();
        }
        $response = FileResponse::fromPath($full);
        $response->setHeader('Cache-Control', 'private, max-age=86400');
        $response->setHeader('X-Content-Type-Options', 'nosniff');
        return $response;
    }
}
