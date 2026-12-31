<?php
/**
 * Session-based CSRF protection (hash_equals comparison).
 */
declare(strict_types=1);

/** Get (or create) the per-session CSRF token. */
function csrf_token(): string
{
    if (empty($_SESSION['_csrf_token']) || !is_string($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf_token'];
}

/** Hidden input for HTML forms. */
function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">';
}

/** Token supplied by the current request (POST field or X-CSRF-Token header). */
function csrf_from_request(): string
{
    $token = $_POST['_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    return is_string($token) ? $token : '';
}

/** Validate a CSRF token against the session token. */
function csrf_verify(?string $token = null): bool
{
    $token = $token ?? csrf_from_request();
    if ($token === '' || empty($_SESSION['_csrf_token']) || !is_string($_SESSION['_csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['_csrf_token'], $token);
}

/** Rotate the CSRF token (e.g. after login). */
function csrf_rotate(): void
{
    $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
}
