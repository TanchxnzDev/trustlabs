<?php

declare(strict_types=1);

namespace Core\Forms;

use Core\Http\UploadedFile;
use Core\Support\Decimal;

/**
 * Form field definitions (django.forms fields), built with static constructors:
 *   FormField::char(max: 100), FormField::email(), FormField::decimal(min: '0'),
 *   FormField::integer(min: 1), FormField::choice(['a' => 'A']), FormField::bool(),
 *   FormField::date(), FormField::file(maxBytes: 10_000_000, mimes: ['image/jpeg']),
 *   FormField::files(max: 20, ...), FormField::json()
 */
final class FormField
{
    private function __construct(
        public readonly string $type,
        public bool $required = true,
        public readonly array $options = [],
        public readonly string $label = '',
        public readonly mixed $initial = null,
    ) {
    }

    public static function char(bool $required = true, ?int $max = null, ?int $min = null, string $label = '', ?string $regex = null, string $regexMessage = 'รูปแบบไม่ถูกต้อง', bool $strip = true): self
    {
        return new self('char', $required, compact('max', 'min', 'regex', 'regexMessage', 'strip'), $label);
    }

    public static function text(bool $required = false, ?int $max = null, string $label = ''): self
    {
        return new self('char', $required, ['max' => $max, 'min' => null, 'regex' => null, 'regexMessage' => '', 'strip' => true], $label);
    }

    public static function email(bool $required = true, string $label = ''): self
    {
        return new self('email', $required, ['max' => 254], $label);
    }

    public static function integer(bool $required = true, ?int $min = null, ?int $max = null, string $label = ''): self
    {
        return new self('integer', $required, compact('min', 'max'), $label);
    }

    public static function decimal(bool $required = true, ?string $min = null, ?string $max = null, int $places = 2, string $label = ''): self
    {
        return new self('decimal', $required, compact('min', 'max', 'places'), $label);
    }

    public static function bool(string $label = ''): self
    {
        return new self('bool', false, [], $label);
    }

    /** @param array<string|int, string> $choices value => label */
    public static function choice(array $choices, bool $required = true, string $label = ''): self
    {
        return new self('choice', $required, ['choices' => $choices], $label);
    }

    public static function multipleChoice(array $choices, bool $required = true, string $label = ''): self
    {
        return new self('multichoice', $required, ['choices' => $choices], $label);
    }

    public static function date(bool $required = true, string $label = ''): self
    {
        return new self('date', $required, [], $label);
    }

    public static function datetime(bool $required = true, string $label = ''): self
    {
        return new self('datetime', $required, [], $label);
    }

    public static function json(bool $required = false, string $label = ''): self
    {
        return new self('json', $required, [], $label);
    }

    public static function file(bool $required = true, int $maxBytes = 10_485_760, array $mimes = [], string $label = ''): self
    {
        return new self('file', $required, compact('maxBytes', 'mimes'), $label);
    }

    public static function files(bool $required = true, int $max = 20, int $maxBytes = 10_485_760, array $mimes = [], string $label = ''): self
    {
        return new self('files', $required, compact('max', 'maxBytes', 'mimes'), $label);
    }

    public static function image(bool $required = true, int $maxBytes = 10_485_760, string $label = ''): self
    {
        return self::file($required, $maxBytes, ['image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif'], $label);
    }

    public static function images(bool $required = true, int $max = 20, int $maxBytes = 10_485_760, string $label = ''): self
    {
        return self::files($required, $max, $maxBytes, ['image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif'], $label);
    }

    public function optional(): self
    {
        $clone = clone $this;
        $clone->required = false;
        return $clone;
    }

    public function isFile(): bool
    {
        return $this->type === 'file' || $this->type === 'files';
    }

    /**
     * Convert and validate a raw value.
     * @throws ValidationError with a single message (field key added by Form)
     */
    public function clean(mixed $raw): mixed
    {
        if ($this->isEmpty($raw)) {
            if ($this->required) {
                throw new ValidationError($this->type === 'file' || $this->type === 'files' ? 'กรุณาแนบไฟล์' : 'กรุณากรอกข้อมูลนี้');
            }
            return match ($this->type) {
                'bool' => false,
                'multichoice', 'files' => [],
                'char', 'email' => '',
                default => null,
            };
        }
        $o = $this->options;
        return match ($this->type) {
            'char' => $this->cleanChar($raw),
            'email' => $this->cleanEmail($raw),
            'integer' => $this->cleanInteger($raw),
            'decimal' => $this->cleanDecimal($raw),
            'bool' => in_array(strtolower((string) (is_bool($raw) ? ($raw ? '1' : '0') : $raw)), ['1', 'true', 'on', 'yes'], true),
            'choice' => !is_array($raw) && in_array((string) $raw, array_map('strval', array_keys($o['choices'])), true)
                ? (string) $raw
                : throw new ValidationError('กรุณาเลือกตัวเลือกที่ถูกต้อง'),
            'multichoice' => $this->cleanMulti($raw),
            'date' => $this->cleanDate($raw),
            'datetime' => $this->cleanDateTime($raw),
            'json' => is_string($raw) ? (json_decode($raw, true) ?? throw new ValidationError('JSON ไม่ถูกต้อง')) : $raw,
            'file' => $this->cleanFile($raw instanceof UploadedFile ? $raw : (is_array($raw) ? ($raw[0] ?? null) : null)),
            'files' => $this->cleanFiles(is_array($raw) ? $raw : [$raw]),
        };
    }

    private function isEmpty(mixed $raw): bool
    {
        return $raw === null || $raw === '' || $raw === [] || (is_string($raw) && trim($raw) === '' && $this->type !== 'char');
    }

    private function cleanChar(mixed $raw): string
    {
        if (is_array($raw)) {
            throw new ValidationError('ข้อมูลไม่ถูกต้อง');
        }
        $v = (string) $raw;
        if ($this->options['strip'] ?? true) {
            $v = trim($v);
        }
        if ($v === '' && $this->required) {
            throw new ValidationError('กรุณากรอกข้อมูลนี้');
        }
        $len = mb_strlen($v);
        if (($this->options['max'] ?? null) !== null && $len > $this->options['max']) {
            throw new ValidationError("ยาวได้ไม่เกิน {$this->options['max']} ตัวอักษร");
        }
        if (($this->options['min'] ?? null) !== null && $len < $this->options['min']) {
            throw new ValidationError("ต้องมีอย่างน้อย {$this->options['min']} ตัวอักษร");
        }
        if (($this->options['regex'] ?? null) !== null && $v !== '' && !preg_match($this->options['regex'], $v)) {
            throw new ValidationError($this->options['regexMessage']);
        }
        return $v;
    }

    private function cleanEmail(mixed $raw): string
    {
        $v = trim((string) $raw);
        if (!filter_var($v, FILTER_VALIDATE_EMAIL) || mb_strlen($v) > 254) {
            throw new ValidationError('อีเมลไม่ถูกต้อง');
        }
        return $v;
    }

    private function cleanInteger(mixed $raw): int
    {
        if (!is_int($raw) && !(is_string($raw) && preg_match('/^\s*-?\d+\s*$/', $raw))) {
            throw new ValidationError('กรุณากรอกตัวเลขจำนวนเต็ม');
        }
        $v = (int) $raw;
        if (($this->options['min'] ?? null) !== null && $v < $this->options['min']) {
            throw new ValidationError("ต้องไม่น้อยกว่า {$this->options['min']}");
        }
        if (($this->options['max'] ?? null) !== null && $v > $this->options['max']) {
            throw new ValidationError("ต้องไม่มากกว่า {$this->options['max']}");
        }
        return $v;
    }

    private function cleanDecimal(mixed $raw): string
    {
        if (!Decimal::isValid($raw)) {
            throw new ValidationError('กรุณากรอกตัวเลข');
        }
        $v = Decimal::of($raw);
        $places = (int) ($this->options['places'] ?? 2);
        if (str_contains($v, '.') && strlen(rtrim(explode('.', $v)[1], '0')) > $places) {
            throw new ValidationError("ทศนิยมได้ไม่เกิน {$places} ตำแหน่ง");
        }
        if (($this->options['min'] ?? null) !== null && Decimal::cmp($v, $this->options['min']) < 0) {
            throw new ValidationError("ต้องไม่น้อยกว่า {$this->options['min']}");
        }
        if (($this->options['max'] ?? null) !== null && Decimal::cmp($v, $this->options['max']) > 0) {
            throw new ValidationError("ต้องไม่มากกว่า {$this->options['max']}");
        }
        return Decimal::round($v, $places);
    }

    private function cleanMulti(mixed $raw): array
    {
        $values = array_map('strval', is_array($raw) ? array_values($raw) : explode(',', (string) $raw));
        $allowed = array_map('strval', array_keys($this->options['choices']));
        foreach ($values as $v) {
            if (!in_array($v, $allowed, true)) {
                throw new ValidationError('กรุณาเลือกตัวเลือกที่ถูกต้อง');
            }
        }
        return $values;
    }

    private function cleanDate(mixed $raw): \DateTimeImmutable
    {
        if ($raw instanceof \DateTimeInterface) {
            return \DateTimeImmutable::createFromInterface($raw);
        }
        $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', substr(trim((string) $raw), 0, 10), local_tz());
        if ($dt === false) {
            throw new ValidationError('วันที่ไม่ถูกต้อง');
        }
        return $dt;
    }

    private function cleanDateTime(mixed $raw): \DateTimeImmutable
    {
        try {
            $dt = $raw instanceof \DateTimeInterface
                ? \DateTimeImmutable::createFromInterface($raw)
                : new \DateTimeImmutable(trim((string) $raw), local_tz());
        } catch (\Exception) {
            throw new ValidationError('วันเวลาไม่ถูกต้อง');
        }
        return $dt->setTimezone(new \DateTimeZone('UTC'));
    }

    private function cleanFile(?UploadedFile $file): ?UploadedFile
    {
        if ($file === null) {
            if ($this->required) {
                throw new ValidationError('กรุณาแนบไฟล์');
            }
            return null;
        }
        if (!$file->isValid()) {
            throw new ValidationError('อัปโหลดไฟล์ไม่สำเร็จ');
        }
        if ($file->size > $this->options['maxBytes']) {
            throw new ValidationError('ไฟล์ใหญ่เกิน ' . round($this->options['maxBytes'] / 1048576, 1) . ' MB');
        }
        if ($this->options['mimes'] !== [] && !in_array($file->mimeType(), $this->options['mimes'], true)) {
            throw new ValidationError('ชนิดไฟล์ไม่รองรับ');
        }
        return $file;
    }

    /** @return list<UploadedFile> */
    private function cleanFiles(array $files): array
    {
        $files = array_values(array_filter($files, fn ($f) => $f instanceof UploadedFile));
        if (count($files) > $this->options['max']) {
            throw new ValidationError("แนบได้ไม่เกิน {$this->options['max']} ไฟล์");
        }
        if ($files === [] && $this->required) {
            throw new ValidationError('กรุณาแนบไฟล์');
        }
        return array_map(fn (UploadedFile $f) => $this->cleanFile($f), $files);
    }
}
