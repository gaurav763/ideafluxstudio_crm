<?php
/**
 * CSRF Token protection helper.
 */

declare(strict_types=1);

function csrf_token(): string
{
    if (empty($_SESSION['_csrf_token']) || !is_string($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf_token" value="' . e(csrf_token()) . '">';
}

function csrf_verify(?string $token = null): bool
{
    $provided = $token ?? ($_POST['_csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!is_string($provided) || $provided === '' || empty($_SESSION['_csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['_csrf_token'], $provided);
}

function csrf_require(): void
{
    if (!csrf_verify()) {
        if (is_api_request()) {
            json_response(['ok' => false, 'error' => 'Invalid or expired security token. Please refresh the page.'], 419);
        }
        flash('error', 'Your form session expired. Please try again.');
        $ref = $_SERVER['HTTP_REFERER'] ?? app_url('dashboard.php');
        redirect($ref);
    }
}
