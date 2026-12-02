<?php

declare(strict_types=1);

namespace Core\Forms;

use Core\Http\Request;

/**
 * django.forms.Form.
 *
 *   final class ContactForm extends Form {
 *       protected function fields(): array {
 *           return ['name' => FormField::char(max: 100), 'phone' => FormField::char(max: 20)];
 *       }
 *       protected function clean_phone(string $v): string { ...; return $v; }   // per field
 *       protected function clean(array $data): array { ...; return $data; }    // whole form
 *   }
 *
 *   $form = ContactForm::fromRequest($request);
 *   if (!$form->isValid()) { ... $form->errors ... }
 *   $data = $form->cleanedData;   // or $form->validated() which throws ValidationError
 */
abstract class Form
{
    /** @var array<string, list<string>> */
    public array $errors = [];
    public array $cleanedData = [];
    private ?bool $valid = null;
    /** @var array<string, FormField> */
    private array $fieldDefs;

    public function __construct(
        public readonly array $data = [],
        public readonly array $files = [],
        public readonly array $context = [],
    ) {
        $this->fieldDefs = $this->fields();
    }

    /** @return array<string, FormField> */
    abstract protected function fields(): array;

    public static function fromRequest(Request $request, array $context = []): static
    {
        return new static($request->data(), $request->files, $context + ['request' => $request]);
    }

    public function isValid(): bool
    {
        if ($this->valid !== null) {
            return $this->valid;
        }
        $this->errors = [];
        $clean = [];
        foreach ($this->fieldDefs as $name => $field) {
            $raw = $field->isFile() ? ($this->files[$name] ?? null) : ($this->data[$name] ?? null);
            try {
                $value = $field->clean($raw);
                $method = 'clean_' . $name;
                if (method_exists($this, $method)) {
                    $value = $this->{$method}($value);
                }
                $clean[$name] = $value;
            } catch (ValidationError $e) {
                $this->errors[$name] = $e->errors['__all__'] ?? array_merge(...array_values($e->errors));
            }
        }
        if ($this->errors === []) {
            try {
                $clean = $this->clean($clean);
            } catch (ValidationError $e) {
                foreach ($e->errors as $field => $messages) {
                    $this->errors[$field] = [...($this->errors[$field] ?? []), ...$messages];
                }
            }
        }
        $this->cleanedData = $this->errors === [] ? $clean : [];
        return $this->valid = $this->errors === [];
    }

    /** Validate or throw a ValidationError (becomes HTTP 400). */
    public function validated(): array
    {
        if (!$this->isValid()) {
            throw new ValidationError($this->errors);
        }
        return $this->cleanedData;
    }

    protected function clean(array $data): array
    {
        return $data;
    }

    public function addError(string $field, string $message): void
    {
        $this->errors[$field][] = $message;
        $this->valid = false;
    }

    public function firstError(?string $field = null): ?string
    {
        if ($field !== null) {
            return $this->errors[$field][0] ?? null;
        }
        foreach ($this->errors as $messages) {
            return $messages[0] ?? null;
        }
        return null;
    }

    /** Value to show back in an <input> after a failed POST. */
    public function value(string $name, mixed $default = ''): mixed
    {
        return $this->data[$name] ?? $default;
    }

    /** @return array<string, FormField> */
    public function fieldDefinitions(): array
    {
        return $this->fieldDefs;
    }
}
