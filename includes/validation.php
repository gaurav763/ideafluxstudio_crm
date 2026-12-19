<?php
/**
 * Server-side input validation helpers.
 */

declare(strict_types=1);

function validate_required(mixed $value, string $fieldLabel): ?string
{
    if (trim((string)($value ?? '')) === '') {
        return "{$fieldLabel} is required.";
    }
    return null;
}

function validate_email_opt(?string $email, string $fieldLabel = 'Email'): ?string
{
    $email = trim((string)$email);
    if ($email === '') {
        return null;
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return "{$fieldLabel} must be a valid email address.";
    }
    return null;
}

function validate_date_opt(?string $date, string $fieldLabel = 'Date'): ?string
{
    $date = trim((string)$date);
    if ($date === '') {
        return null;
    }
    $dt = DateTime::createFromFormat('Y-m-d', $date);
    if (!$dt || $dt->format('Y-m-d') !== $date) {
        return "{$fieldLabel} must be a valid YYYY-MM-DD date.";
    }
    return null;
}

function validate_positive_amount(mixed $amount, string $fieldLabel = 'Amount'): ?string
{
    if (!is_numeric($amount) || (float)$amount <= 0) {
        return "{$fieldLabel} must be greater than zero.";
    }
    return null;
}

function validate_upload(array $file, array $allowedExtensions, array $allowedMimes, int $maxBytes = 5242880): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'File upload failed or no file was selected.'];
    }
    if (($file['size'] ?? 0) <= 0 || ($file['size'] ?? 0) > $maxBytes) {
        return ['ok' => false, 'error' => 'File size must be between 1 byte and ' . format_bytes($maxBytes) . '.'];
    }
    $original = (string)($file['name'] ?? '');
    $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExtensions, true)) {
        return ['ok' => false, 'error' => 'Unsupported file extension. Allowed: ' . implode(', ', $allowedExtensions)];
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string)$finfo->file($file['tmp_name']);
    if (!in_array($mime, $allowedMimes, true)) {
        return ['ok' => false, 'error' => 'File content type is not allowed.'];
    }
    return ['ok' => true, 'ext' => $ext, 'mime' => $mime, 'original' => sanitize_filename($original)];
}
