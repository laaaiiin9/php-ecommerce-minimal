<?php

class Validator
{
    private PDO $pdo;
    private array $errors = [];

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function required(string $field, $value, ?string $message = null)
    {
        if (trim((string) $value) === '') {
            $this->errors[$field] = $message ?? "$field is required.";
        }
    }

    public function email(string $field, $value)
    {
        if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
            $this->errors[$field] = "Invalid email address.";
        }
    }

    public function min(string $field, $value, int $length)
    {
        if (strlen((string) $value) < $length) {
            $this->errors[$field] = "$field must be at least $length characters.";
        }
    }

    public function max(string $field, $value, int $length)
    {
        if (strlen((string) $value) > $length) {
            $this->errors[$field] = "$field must not exceed $length characters.";
        }
    }

    public function same(string $field, $value, $other, ?string $message = null)
    {
        if ($value !== $other) {
            $this->errors[$field] = $message ?? "$field does not match.";
        }
    }

    public function unique(
        string $field,
        $value,
        string $table,
        ?string $column = null,
        ?int $ignoreId = null,
        string $idColumn = 'id'
    ) {
        $column ??= $field;

        $sql = "SELECT COUNT(*) FROM `$table` WHERE `$column` = ?";

        $params = [$value];

        if ($ignoreId !== null) {
            $sql .= " AND `$idColumn` != ?";
            $params[] = $ignoreId;
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        if ($stmt->fetchColumn() > 0) {
            $this->errors[$field] = ucfirst($field) . " already exists.";
        }
    }

    public function numeric(string $field, $value, ?string $message = null)
    {
        if ($value === '' || $value === null || !is_numeric($value)) {
            $this->errors[$field] = $message ?? ucfirst($field) . " must be a number.";
        }
    }

    public function min_value(string $field, $value, float $min, ?string $message = null)
    {
        if (!is_numeric($value) || (float) $value < $min) {
            $this->errors[$field] = $message ?? ucfirst($field) . " must be at least $min.";
        }
    }

    public function image(
        string $field,
        ?array $file,
        bool $required = true,
        int $maxSizeMb = 2,
        array $allowedTypes = ['image/jpeg', 'image/png', 'image/webp']
    ) {
        $noFileSelected = !$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE;

        if ($noFileSelected) {
            if ($required) {
                $this->errors[$field] = ucfirst($field) . " is required.";
            }
            return;
        }

        if ($file['error'] !== UPLOAD_ERR_OK) {
            $this->errors[$field] = "There was a problem uploading the $field.";
            return;
        }

        if (!is_uploaded_file($file['tmp_name'])) {
            $this->errors[$field] = "Invalid file upload.";
            return;
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);

        if (!in_array($mime, $allowedTypes, true)) {
            $this->errors[$field] = "The $field must be a JPG, PNG, or WEBP image.";
            return;
        }

        $maxBytes = $maxSizeMb * 1024 * 1024;
        if ($file['size'] > $maxBytes) {
            $this->errors[$field] = "The $field must not exceed {$maxSizeMb}MB.";
        }
    }

    public function addError(string $field, string $message)
    {
        $this->errors[$field] = $message;
    }

    public function errors(): array
    {
        return $this->errors;
    }

    public function passes(): bool
    {
        return empty($this->errors);
    }
}