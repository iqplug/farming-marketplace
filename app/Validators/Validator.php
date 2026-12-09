<?php

namespace IqpBox\Validators;

use IqpBox\Http\Exceptions\ValidationException;

/**
 * Unified validator — centralized rules for forms, uploads, APIs, AJAX, imports.
 * Supports field-level and cross-field validation.
 * Throws ValidationException on failure with detailed error map.
 */
final class Validator
{
    /** @var array<string, array> */
    private array $rules = [];

    /** @var array<string, array> */
    private array $messages = [];

    /** @var array<string, mixed> */
    private array $data = [];

    /** @var array<string, string> */
    private array $errors = [];

    private bool $stopOnFirstError = false;

    /**
     * Create a new validator instance.
     */
    public static function make(array $data, array $rules): self
    {
        return new self($data, $rules);
    }

    public function __construct(array $data = [], array $rules = [])
    {
        $this->data = $data;
        $this->rules = $rules;
    }

    /**
     * Set custom error messages.
     * Format: ['field.rule' => 'Custom message']
     */
    public function messages(array $messages): self
    {
        $this->messages = $messages;
        return $this;
    }

    /**
     * Stop on first validation error.
     */
    public function stopOnFirstError(): self
    {
        $this->stopOnFirstError = true;
        return $this;
    }

    /**
     * Validate and throw exception on failure.
     */
    public function validate(): bool
    {
        if (!$this->passes()) {
            throw new ValidationException('Validation failed', $this->errors);
        }
        return true;
    }

    /**
     * Check if validation passes (doesn't throw).
     */
    public function passes(): bool
    {
        $this->errors = [];

        foreach ($this->rules as $field => $rules) {
            $ruleList = is_string($rules) ? explode('|', $rules) : $rules;

            foreach ($ruleList as $rule) {
                if ($this->stopOnFirstError && !empty($this->errors)) {
                    break 2;
                }

                $this->validateField($field, $rule);
            }
        }

        return empty($this->errors);
    }

    /**
     * Get validation errors.
     * @return array<string, string>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * Get error for specific field.
     */
    public function error(string $field): ?string
    {
        return $this->errors[$field] ?? null;
    }

    /**
     * Check if field has error.
     */
    public function hasError(string $field): bool
    {
        return isset($this->errors[$field]);
    }

    /**
     * Get validated data (only fields with rules).
     */
    public function validated(): array
    {
        $validated = [];
        foreach ($this->rules as $field => $_) {
            if (isset($this->data[$field])) {
                $validated[$field] = $this->data[$field];
            }
        }
        return $validated;
    }

    private function validateField(string $field, string $ruleString): void
    {
        // Parse rule syntax: "rule:param1,param2"
        $parts = explode(':', $ruleString, 2);
        $rule = trim($parts[0]);
        $params = $parts[1] ?? '';
        $value = $this->data[$field] ?? null;

        $ruleMethod = 'rule' . ucfirst($rule);
        if (!method_exists($this, $ruleMethod)) {
            return; // Skip unknown rules
        }

        if (!$this->$ruleMethod($field, $value, $params)) {
            $this->errors[$field] = $this->getErrorMessage($field, $rule, $params);
        }
    }

    private function getErrorMessage(string $field, string $rule, string $params): string
    {
        $key = "{$field}.{$rule}";
        if (isset($this->messages[$key])) {
            return $this->messages[$key];
        }

        return match ($rule) {
            'required' => "{$field} is required.",
            'email' => "{$field} must be a valid email.",
            'min' => "{$field} must be at least {$params} characters.",
            'max' => "{$field} must not exceed {$params} characters.",
            'in' => "{$field} must be one of: {$params}",
            'confirmed' => "{$field} confirmation does not match.",
            'numeric' => "{$field} must be numeric.",
            'integer' => "{$field} must be an integer.",
            'unique' => "{$field} is already in use.",
            'exists' => "{$field} does not exist.",
            'url' => "{$field} must be a valid URL.",
            'phone' => "{$field} must be a valid phone number.",
            'array' => "{$field} must be an array.",
            'mimes' => "{$field} has an invalid file type.",
            'file_size' => "{$field} exceeds maximum file size.",
            default => "{$field} validation failed.",
        };
    }

    // ============ Validation Rules ============

    private function ruleRequired(string $field, mixed $value, string $params): bool
    {
        if (is_null($value)) {
            return false;
        }
        if (is_string($value)) {
            return trim($value) !== '';
        }
        if (is_array($value)) {
            return count($value) > 0;
        }
        return true;
    }

    private function ruleEmail(string $field, mixed $value, string $params): bool
    {
        if ($this->isEmpty($value)) {
            return true; // Optional unless 'required' is set
        }
        return filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
    }

    private function ruleUrl(string $field, mixed $value, string $params): bool
    {
        if ($this->isEmpty($value)) {
            return true;
        }
        return filter_var($value, FILTER_VALIDATE_URL) !== false;
    }

    private function rulePhone(string $field, mixed $value, string $params): bool
    {
        if ($this->isEmpty($value)) {
            return true;
        }
        // Simple phone validation: 10-15 digits, possibly with +, -, spaces
        return (bool)preg_match('/^\+?[0-9\s\-\(\)]{9,15}$/', (string)$value);
    }

    private function ruleMin(string $field, mixed $value, string $params): bool
    {
        if ($this->isEmpty($value)) {
            return true;
        }
        $min = (int)$params;
        if (is_string($value)) {
            return strlen($value) >= $min;
        }
        if (is_array($value)) {
            return count($value) >= $min;
        }
        if (is_numeric($value)) {
            return (int)$value >= $min;
        }
        return false;
    }

    private function ruleMax(string $field, mixed $value, string $params): bool
    {
        if ($this->isEmpty($value)) {
            return true;
        }
        $max = (int)$params;
        if (is_string($value)) {
            return strlen($value) <= $max;
        }
        if (is_array($value)) {
            return count($value) <= $max;
        }
        if (is_numeric($value)) {
            return (int)$value <= $max;
        }
        return false;
    }

    private function ruleIn(string $field, mixed $value, string $params): bool
    {
        if ($this->isEmpty($value)) {
            return true;
        }
        $allowed = array_map('trim', explode(',', $params));
        return in_array((string)$value, $allowed, true);
    }

    private function ruleNumeric(string $field, mixed $value, string $params): bool
    {
        if ($this->isEmpty($value)) {
            return true;
        }
        return is_numeric($value);
    }

    private function ruleInteger(string $field, mixed $value, string $params): bool
    {
        if ($this->isEmpty($value)) {
            return true;
        }
        return is_int($value) || (is_string($value) && (string)(int)$value === $value);
    }

    private function ruleArray(string $field, mixed $value, string $params): bool
    {
        if ($this->isEmpty($value)) {
            return true;
        }
        return is_array($value);
    }

    private function ruleConfirmed(string $field, mixed $value, string $params): bool
    {
        $confirmField = "{$field}_confirmation";
        if (!isset($this->data[$confirmField])) {
            return false;
        }
        return $this->data[$confirmField] === $value;
    }

    private function ruleMimes(string $field, mixed $value, string $params): bool
    {
        if ($this->isEmpty($value)) {
            return true;
        }

        // For uploaded files (array with 'type' key)
        if (is_array($value) && isset($value['type'])) {
            $allowed = array_map('trim', explode(',', $params));
            $mime = $value['type'];
            return in_array($mime, $allowed, true);
        }

        // For string mime type
        if (is_string($value)) {
            $allowed = array_map('trim', explode(',', $params));
            return in_array($value, $allowed, true);
        }

        return false;
    }

    private function ruleFile_size(string $field, mixed $value, string $params): bool
    {
        if ($this->isEmpty($value)) {
            return true;
        }

        // For uploaded files
        if (is_array($value) && isset($value['size'])) {
            $maxBytes = $this->parseFileSize($params);
            return $value['size'] <= $maxBytes;
        }

        // For numeric byte size
        if (is_numeric($value)) {
            $maxBytes = $this->parseFileSize($params);
            return (int)$value <= $maxBytes;
        }

        return false;
    }

    private function ruleUnique(string $field, mixed $value, string $params): bool
    {
        if ($this->isEmpty($value)) {
            return true;
        }

        // Format: "table:column" or "table:column:ignore_id"
        $parts = explode(':', $params);
        if (count($parts) < 2) {
            return true; // Invalid config
        }

        $table = $parts[0];
        $column = $parts[1];
        $ignoreId = $parts[2] ?? null;
        // Names go into the SQL itself, so only plain identifiers are accepted (checkup F-06).
        if (!preg_match('/^[a-z_][a-z0-9_]{0,63}$/', $table) || !preg_match('/^[a-z_][a-z0-9_]{0,63}$/', $column)) {
            throw new \InvalidArgumentException('Invalid unique rule: ' . $params);
        }

        $query = "SELECT COUNT(*) as cnt FROM `{$table}` WHERE `{$column}` = ?";
        $bindings = [$value];

        if ($ignoreId) {
            $query .= " AND id != ?";
            $bindings[] = $ignoreId;
        }

        $result = \DB::fetch($query, $bindings);
        return ($result['cnt'] ?? 0) === 0;
    }

    private function ruleExists(string $field, mixed $value, string $params): bool
    {
        if ($this->isEmpty($value)) {
            return true;
        }

        // Format: "table:column"
        $parts = explode(':', $params);
        if (count($parts) < 2) {
            return true; // Invalid config
        }

        $table = $parts[0];
        $column = $parts[1];
        // Names go into the SQL itself, so only plain identifiers are accepted (checkup F-06).
        if (!preg_match('/^[a-z_][a-z0-9_]{0,63}$/', $table) || !preg_match('/^[a-z_][a-z0-9_]{0,63}$/', $column)) {
            throw new \InvalidArgumentException('Invalid exists rule: ' . $params);
        }

        $result = \DB::fetch("SELECT COUNT(*) as cnt FROM `{$table}` WHERE `{$column}` = ? LIMIT 1", [$value]);
        return ($result['cnt'] ?? 0) > 0;
    }

    private function isEmpty(mixed $value): bool
    {
        return is_null($value) || (is_string($value) && trim($value) === '');
    }

    private function parseFileSize(string $size): int
    {
        $units = ['b' => 1, 'kb' => 1024, 'mb' => 1024 ** 2, 'gb' => 1024 ** 3];
        $size = strtolower(trim($size));

        foreach ($units as $unit => $multiplier) {
            if (str_ends_with($size, $unit)) {
                $value = (int)substr($size, 0, -strlen($unit));
                return $value * $multiplier;
            }
        }

        return (int)$size;
    }
}
