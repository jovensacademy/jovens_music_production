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

    $rawHost = trim((string) env('DB_HOST', 'localhost'));
    $host = preg_replace('#^https?://#i', '', $rawHost) ?? $rawHost;
    $host = rtrim(trim($host), '/');
    if ($host === '') {
        $host = 'localhost';
    }

    $port = trim((string) env('DB_PORT', '3306'));
    if ($port === '' || !ctype_digit($port)) {
        $port = '3306';
    }
    $socket = trim((string) env('DB_SOCKET', ''));
    $name = trim((string) env('DB_NAME', ''));
    $user = trim((string) env('DB_USER', 'root'));
    $pass = (string) env('DB_PASS', '');

    if ($name === '') {
        throw new RuntimeException('Database name is not configured.');
    }

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_STRINGIFY_FETCHES  => false,
    ];

    if ($socket !== '') {
        $primaryDsn = "mysql:unix_socket={$socket};dbname={$name};charset=utf8mb4";
    } elseif (strcasecmp($host, 'localhost') === 0) {
        // Omit port for 'localhost' so mysqlnd uses the local Unix socket on Linux (Hostinger grants @'localhost').
        $primaryDsn = "mysql:host=localhost;dbname={$name};charset=utf8mb4";
    } else {
        $primaryDsn = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
    }

    try {
        $pdo = new PDO($primaryDsn, $user, $pass, $options);
    } catch (PDOException $firstError) {
        $driverCode = (int) ($firstError->errorInfo[1] ?? 0);
        $errMsg = $firstError->getMessage();
        // On Linux/Hostinger Cloud Hosting, if DB_HOST was set to the site domain or a dual-stack hostname,
        // PHP may connect via public IPv6 (@'2a02:4780:...'), which MySQL denies (1045) because grants are
        // scoped to @'localhost' / @'127.0.0.1' / IPv4. Retry local socket, IPv4 loopback, and IPv4 DNS.
        $nonLocalGrantDenied = ($driverCode === 1045 && !str_contains($errMsg, "@'localhost'"));
        if ($driverCode !== 2002 && !$nonLocalGrantDenied) {
            throw $firstError;
        }

        $fallbackDsns = [
            "mysql:host=localhost;dbname={$name};charset=utf8mb4",
            "mysql:host=127.0.0.1;port={$port};dbname={$name};charset=utf8mb4",
        ];
        if (
            strcasecmp($host, 'localhost') !== 0
            && $host !== '127.0.0.1'
            && filter_var($host, FILTER_VALIDATE_IP) === false
        ) {
            $ipv4 = gethostbyname($host);
            if ($ipv4 !== $host && filter_var($ipv4, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
                $fallbackDsns[] = "mysql:host={$ipv4};port={$port};dbname={$name};charset=utf8mb4";
            }
        }

        $lastError = $firstError;
        foreach (array_unique($fallbackDsns) as $candidateDsn) {
            if ($candidateDsn === $primaryDsn) {
                continue;
            }
            try {
                $pdo = new PDO($candidateDsn, $user, $pass, $options);
                break;
            } catch (PDOException $retryError) {
                $lastError = $retryError;
            }
        }

        if (!($pdo instanceof PDO)) {
            throw $lastError;
        }
    }

    // Keep MySQL's CURRENT_TIMESTAMP in UTC so created_at is consistent everywhere.
    $pdo->exec("SET time_zone = '+00:00'");

    return $pdo;
}
