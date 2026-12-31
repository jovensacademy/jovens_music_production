<?php
/**
 * Router for PHP's built-in development server:
 *
 *   php -S 127.0.0.1:8000 router.php
 *
 * Production should use Apache (.htaccess is included) or Nginx with an equivalent
 * configuration that points the document root at this directory and denies dotfiles and
 * application internals. The built-in server ignores .htaccess, so this router applies
 * the same protections for local development.
 */
declare(strict_types=1);

$uri = rawurldecode((string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/'));

// Never expose dotfiles, internals, docs or secrets.
$blocked = preg_match('#^/(?:\.|config/|includes/|services/|database/|logs/|tools/|vendor/(?:phpdotenv|vlucas|graham-campbell|symfony|ralouphie|phpmailer|phpoption)/)#i', $uri)
    || preg_match('/\.(?:sql|log|md|lock|ini|bak|sh|yml|yaml|pem|json)$/i', $uri);

if ($blocked) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Not found\n";
    return true;
}

// Let the built-in server serve existing static files and PHP endpoints normally.
return false;
