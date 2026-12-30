<?php
/**
 * Shared utility helpers.
 */
declare(strict_types=1);

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function jsonResponse(array $data, int $statusCode = 200): never
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function getClientIp(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}

function logAppError(string $message, array $context = []): void
{
    $logFile = BASE_PATH . '/logs/app.log';
    $line = sprintf(
        "[%s] %s %s\n",
        date('Y-m-d H:i:s'),
        $message,
        $context ? json_encode($context, JSON_UNESCAPED_UNICODE) : ''
    );
    @file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
}

function getSupportedTimezones(): array
{
    return [
        'Asia/Kolkata'         => 'India Standard Time (Asia/Kolkata)',
        'America/New_York'     => 'Eastern Time (America/New_York)',
        'America/Chicago'      => 'Central Time (America/Chicago)',
        'America/Denver'       => 'Mountain Time (America/Denver)',
        'America/Los_Angeles'  => 'Pacific Time (America/Los_Angeles)',
        'America/Anchorage'    => 'Alaska Time (America/Anchorage)',
        'Pacific/Honolulu'     => 'Hawaii Time (Pacific/Honolulu)',
        'America/Toronto'      => 'Eastern Time - Canada (America/Toronto)',
        'America/Winnipeg'     => 'Central Time - Canada (America/Winnipeg)',
        'America/Edmonton'     => 'Mountain Time - Canada (America/Edmonton)',
        'America/Vancouver'    => 'Pacific Time - Canada (America/Vancouver)',
        'America/Halifax'      => 'Atlantic Time - Canada (America/Halifax)',
        'America/St_Johns'     => 'Newfoundland Time (America/St_Johns)',
    ];
}
