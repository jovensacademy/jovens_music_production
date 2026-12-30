<?php
/**
 * Input sanitization, validation, and rate limiting helpers.
 */
declare(strict_types=1);

function sanitizeText(?string $value, int $maxLength = 255): string
{
    $clean = trim((string) $value);
    $clean = strip_tags($clean);
    $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $clean) ?? $clean;
    if (mb_strlen($clean, 'UTF-8') > $maxLength) {
        $clean = mb_substr($clean, 0, $maxLength, 'UTF-8');
    }
    return $clean;
}

function isValidEmail(string $email): bool
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function isValidPhone(string $phone): bool
{
    $digits = preg_replace('/\D+/', '', $phone) ?? '';
    return strlen($digits) >= 7 && strlen($digits) <= 15;
}

function isValidTimezone(string $tz): bool
{
    if ($tz === '') {
        return false;
    }
    return in_array($tz, timezone_identifiers_list(), true);
}

/**
 * Simple session + IP rate limiter for form submissions.
 */
function checkRateLimit(string $key, int $maxAttempts = 5, int $windowSeconds = 300): bool
{
    $now = time();
    if (!isset($_SESSION['rate_limits'][$key])) {
        $_SESSION['rate_limits'][$key] = [];
    }

    $_SESSION['rate_limits'][$key] = array_values(array_filter(
        $_SESSION['rate_limits'][$key],
        static fn(int $ts): bool => ($now - $ts) < $windowSeconds
    ));

    if (count($_SESSION['rate_limits'][$key]) >= $maxAttempts) {
        return false;
    }

    $_SESSION['rate_limits'][$key][] = $now;
    return true;
}
