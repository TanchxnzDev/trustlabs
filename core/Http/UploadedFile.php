<?php

declare(strict_types=1);

namespace Core\Http;

use RuntimeException;

/** An uploaded file (django.core.files.uploadedfile.UploadedFile). */
class UploadedFile
{
    public function __construct(
        public readonly string $clientName,
        public readonly string $tmpPath,
        public readonly int $size,
        public readonly int $error = UPLOAD_ERR_OK,
        private readonly bool $testMode = false,
    ) {
    }

    /** Turn PHP's $_FILES layout into UploadedFile objects (lists stay lists). */
    public static function normalize(array $files): array
    {
        $out = [];
        foreach ($files as $key => $spec) {
            if (!is_array($spec) || !isset($spec['name'])) {
                continue;
            }
            if (is_array($spec['name'])) {
                $list = [];
                foreach (array_keys($spec['name']) as $i) {
                    if (($spec['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                        continue;
                    }
                    $list[] = new self(
                        (string) $spec['name'][$i],
                        (string) $spec['tmp_name'][$i],
                        (int) $spec['size'][$i],
                        (int) $spec['error'][$i],
                    );
                }
                $out[$key] = $list;
            } elseif (($spec['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $out[$key] = new self((string) $spec['name'], (string) $spec['tmp_name'], (int) $spec['size'], (int) $spec['error']);
            }
        }
        return $out;
    }

    /** Wrap an existing local file as an upload (used by tests and the legacy importer). */
    public static function fromPath(string $path, ?string $clientName = null): self
    {
        return new self($clientName ?? basename($path), $path, (int) filesize($path), UPLOAD_ERR_OK, true);
    }

    public function isValid(): bool
    {
        return $this->error === UPLOAD_ERR_OK && ($this->testMode || is_uploaded_file($this->tmpPath));
    }

    /** MIME type sniffed from the file content, never from the client. */
    public function mimeType(): string
    {
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        return (string) $finfo->file($this->tmpPath);
    }

    public function extension(): string
    {
        return strtolower(pathinfo($this->clientName, PATHINFO_EXTENSION));
    }

    public function contents(): string
    {
        return (string) file_get_contents($this->tmpPath);
    }

    public function moveTo(string $target): void
    {
        $dir = dirname($target);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException("Cannot create directory {$dir}");
        }
        $ok = $this->testMode ? copy($this->tmpPath, $target) : move_uploaded_file($this->tmpPath, $target);
        if (!$ok) {
            throw new RuntimeException('Could not store uploaded file.');
        }
    }
}
