<?php
/**
 * Router for PHP's built-in development server:
 *
 *   php -S 127.0.0.1:8000 router.php
 *
 * Production uses Apache (.htaccess) or Nginx; if this file is ever requested directly
 * under Apache / PHP-FPM, refuse immediately.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli-server') {
    http_response_code(403);
    exit;
}

$uri = rawurldecode((string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/'));

// Never expose dotfiles/dot-dirs, internals, docs, dev prototypes, or secrets.
$blocked = preg_match('#^/(?:\.|router\.php$|demo\.html$|course-application\.html$|masterclass-register\.html$|music-launch-event\.html$|config/|includes/|services/|database/|logs/|tools/|vendor/(?:autoload\.php$|composer/|phpdotenv/|vlucas/|graham-campbell/|symfony/|ralouphie/|phpmailer/|phpoption/))#i', $uri)
    || preg_match('/\.(?:sql|log|md|lock|ini|bak|sh|yml|yaml|pem|json|gs|py|tmp|swp|dist|example)$/i', $uri);

if ($blocked) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Not found\n";
    return true;
}

// Let the built-in server serve existing static files and PHP endpoints normally.
return false;
