<?php
/**
 * Application bootstrap: environment, error handling, security headers, session, helpers.
 * Included by every PHP entry point (web pages, API endpoints, admin, CLI scripts).
 */
declare(strict_types=1);

if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__));
}

require_once __DIR__ . '/env.php';
require_once __DIR__ . '/database.php';

date_default_timezone_set('UTC');

// ---------------------------------------------------------------------------
// Error handling: never show errors/stack traces to users; log everything.
// ---------------------------------------------------------------------------
$logDir = BASE_PATH . '/logs';
if (!is_dir($logDir)) {
    @mkdir($logDir, 0775, true);
}
$logFile = $logDir . '/app.log';

ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', $logFile);
error_reporting(E_ALL);

set_exception_handler(static function (Throwable $e): void {
    error_log(sprintf(
        '[uncaught] %s: %s in %s:%d%s%s',
        get_class($e),
        $e->getMessage(),
        $e->getFile(),
        $e->getLine(),
        PHP_EOL,
        $e->getTraceAsString()
    ));
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
    }
    $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
    $xrw = $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '';
    if (str_contains($accept, 'application/json') || strcasecmp($xrw, 'XMLHttpRequest') === 0) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'Something went wrong. Please try again.', 'error' => ['code' => 'server_error', 'message' => 'Something went wrong. Please try again.']]);
    } else {
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Something went wrong</title></head><body style="font-family:system-ui,sans-serif;background:#0a0a0a;color:#fff;display:grid;place-items:center;min-height:100vh;margin:0"><div style="text-align:center;padding:24px"><h1 style="font-size:22px">Something went wrong</h1><p style="color:#9a9a9a">Please try again in a moment.</p><p><a href="/" style="color:#d4a853">Back to home</a></p></div></body></html>';
    }
});

require_once BASE_PATH . '/includes/helpers.php';
require_once BASE_PATH . '/includes/csrf.php';
require_once BASE_PATH . '/includes/validation.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/google-sheets-webhook.php';
require_once BASE_PATH . '/services/GoogleSheetsService.php';
require_once BASE_PATH . '/services/LocationService.php';
require_once BASE_PATH . '/services/MailerService.php';

// ---------------------------------------------------------------------------
// Web-only setup: security headers + hardened session cookie
// ---------------------------------------------------------------------------
if (PHP_SAPI !== 'cli' && !defined('BOOTSTRAP_NO_HTTP')) {
    if (!headers_sent()) {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: geolocation=(self), camera=(), microphone=()');
        header(
            "Content-Security-Policy: default-src 'self'; "
            . "script-src 'self' https://www.googletagmanager.com; "
            . "style-src 'self' 'unsafe-inline'; "
            . "img-src 'self' data: https://*.google-analytics.com https://*.googletagmanager.com; "
            . "font-src 'self' data:; "
            . "media-src 'self' blob:; "
            . "connect-src 'self' https://*.google-analytics.com https://*.analytics.google.com https://*.googletagmanager.com; "
            . "form-action 'self'; base-uri 'self'; frame-ancestors 'self'; object-src 'none'"
        );
        if (is_https_request()) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
    }

    if (session_status() !== PHP_SESSION_ACTIVE) {
        $secure = is_https_request() || strtolower((string) env('APP_ENV', 'production')) === 'production';
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');
        session_name((string) env('SESSION_NAME', 'jovens_session'));
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}
