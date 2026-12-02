<?php

declare(strict_types=1);

namespace Core\Http;

/** Response with binary content or a file on disk (PDF, ZIP, images). */
class FileResponse extends Response
{
    private ?string $path = null;

    public static function fromString(string $bytes, string $contentType, ?string $filename = null, bool $inline = true): self
    {
        $r = new self($bytes, 200, ['Content-Type' => $contentType, 'Content-Length' => (string) strlen($bytes)]);
        $r->disposition($filename, $inline);
        return $r;
    }

    public static function fromPath(string $path, ?string $contentType = null, ?string $filename = null, bool $inline = true): self
    {
        if (!is_file($path)) {
            throw new HttpException(404, 'File not found');
        }
        $type = $contentType ?? ((new \finfo(FILEINFO_MIME_TYPE))->file($path) ?: 'application/octet-stream');
        $r = new self('', 200, ['Content-Type' => $type, 'Content-Length' => (string) filesize($path)]);
        $r->path = $path;
        $r->disposition($filename, $inline);
        return $r;
    }

    private function disposition(?string $filename, bool $inline): void
    {
        if ($filename === null) {
            return;
        }
        $ascii = preg_replace('/[^A-Za-z0-9._-]/', '_', $filename);
        $this->setHeader(
            'Content-Disposition',
            sprintf('%s; filename="%s"; filename*=UTF-8\'\'%s', $inline ? 'inline' : 'attachment', $ascii, rawurlencode($filename)),
        );
    }

    protected function sendBody(): void
    {
        if ($this->path !== null) {
            readfile($this->path);
            return;
        }
        parent::sendBody();
    }

    public function bytes(): string
    {
        return $this->path !== null ? (string) file_get_contents($this->path) : $this->content;
    }
}
