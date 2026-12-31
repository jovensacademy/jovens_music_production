<?php
/**
 * PDO MySQL connection (singleton per request).
 * Prepared statements only: native prepares, exceptions on error, UTC session timezone.
 */
declare(strict_types=1);

require_once __DIR__ . '/env.php';

/**
 * @return PDO
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = (string) env('DB_HOST', '127.0.0.1');
    $port = (string) env('DB_PORT', '3306');
    $name = (string) env('DB_NAME', '');
    $user = (string) env('DB_USER', 'root');
    $pass = (string) env('DB_PASS', '');

    if ($name === '') {
        throw new RuntimeException('Database name is not configured.');
    }

    $dsn = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_STRINGIFY_FETCHES  => false,
    ]);
    // Keep MySQL's CURRENT_TIMESTAMP in UTC so created_at is consistent everywhere.
    $pdo->exec("SET time_zone = '+00:00'");

    return $pdo;
}
