<?php
/**
 * Environment loader (.env → environment variables via vlucas/phpdotenv).
 * .env lives in the project root and is never web-accessible.
 */
declare(strict_types=1);

if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__));
}

if (!function_exists('env')) {
    /**
     * Read an environment variable with type coercion (true/false/null/empty).
     */
    function env(string $key, mixed $default = null): mixed
    {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
        if ($value === false || $value === null) {
            return $default;
        }
        if (!is_string($value)) {
            return $value;
        }
        return match (strtolower(trim($value))) {
            'true', '(true)' => true,
            'false', '(false)' => false,
            'null', '(null)' => null,
            'empty', '(empty)' => '',
            default => $value,
        };
    }
}

if (!function_exists('env_int')) {
    function env_int(string $key, int $default): int
    {
        $v = env($key);
        return is_numeric($v) ? (int) $v : $default;
    }
}

if (!function_exists('env_bool')) {
    function env_bool(string $key, bool $default = false): bool
    {
        $v = env($key);
        if (is_bool($v)) {
            return $v;
        }
        if ($v === null || $v === '') {
            return $default;
        }
        return filter_var($v, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $default;
    }
}

// Load .env once (if present). Real environment variables win (immutable).
if (!defined('ENV_LOADED')) {
    define('ENV_LOADED', true);
    $envFile = BASE_PATH . '/.env';
    $autoload = BASE_PATH . '/vendor/autoload.php';
    if (is_file($autoload)) {
        require_once $autoload;
    }
    if (is_file($envFile)) {
        $loadedViaDotenv = false;
        if (class_exists(\Dotenv\Dotenv::class)) {
            try {
                \Dotenv\Dotenv::createImmutable(BASE_PATH)->safeLoad();
                $loadedViaDotenv = true;
            } catch (\Throwable $e) {
                error_log('[env] Dotenv parse error, falling back to line parser: ' . $e->getMessage());
            }
        }
        if (!$loadedViaDotenv) {
            // Minimal fallback parser when Composer dependencies are unavailable or .env has unquoted spaces.
            $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
            foreach ($lines as $idx => $line) {
                if ($idx === 0) {
                    $line = preg_replace('/^\xEF\xBB\xBF/', '', $line) ?? $line;
                }
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                    continue;
                }
                [$k, $v] = explode('=', $line, 2);
                $k = trim($k);
                $v = trim($v);
                if (strlen($v) >= 2 && (($v[0] === '"' && str_ends_with($v, '"')) || ($v[0] === "'" && str_ends_with($v, "'")))) {
                    $v = substr($v, 1, -1);
                }
                if ($k !== '' && !array_key_exists($k, $_ENV)) {
                    $_ENV[$k] = $v;
                    putenv("{$k}={$v}");
                }
            }
        }
    }
}
