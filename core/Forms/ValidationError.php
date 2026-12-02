<?php

declare(strict_types=1);

namespace Core\Forms;

/**
 * django.core.exceptions.ValidationError.
 *   throw new ValidationError('ข้อความ');                       // non-field error
 *   throw new ValidationError(['phone' => ['เบอร์ไม่ถูกต้อง']]); // per field
 * When thrown out of a controller it becomes a 400 JSON/HTML response.
 */
class ValidationError extends \RuntimeException
{
    /** @var array<string, list<string>> */
    public readonly array $errors;

    public function __construct(string|array $errors, public readonly int $status = 400)
    {
        if (is_string($errors)) {
            $errors = ['__all__' => [$errors]];
        }
        $normalized = [];
        foreach ($errors as $field => $messages) {
            $normalized[(string) $field] = array_values(array_map('strval', (array) $messages));
        }
        $this->errors = $normalized;
        $first = reset($normalized);
        parent::__construct($first ? $first[0] : 'ข้อมูลไม่ถูกต้อง');
    }

    /** DRF-style payload: {"detail": "...", "errors": {...}} */
    public function toArray(): array
    {
        return ['detail' => $this->getMessage(), 'errors' => $this->errors];
    }
}
