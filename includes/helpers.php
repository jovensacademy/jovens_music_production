<?php
/**
 * Shared helpers: escaping, JSON responses, redirects, IP handling, rate limiting, time formatting.
 */
declare(strict_types=1);

/** HTML-escape for output. */
function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Whether the current request arrived over HTTPS. */
function is_https_request(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if ((string) ($_SERVER['SERVER_PORT'] ?? '') === '443') {
        return true;
    }
    return false;
}

/**
 * Client IP address. X-Forwarded-For is only honoured when TRUST_PROXY=true
 * (set this only when the app runs behind a trusted reverse proxy / load balancer).
 */
function client_ip(): string
{
    $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    if (env_bool('TRUST_PROXY', false)) {
        $forwarded = (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
        if ($forwarded !== '') {
            $first = trim(explode(',', $forwarded)[0]);
            if (filter_var($first, FILTER_VALIDATE_IP)) {
                return $first;
            }
        }
        $cf = (string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? '');
        if ($cf !== '' && filter_var($cf, FILTER_VALIDATE_IP)) {
            return $cf;
        }
    }
    return filter_var($remote, FILTER_VALIDATE_IP) ? $remote : '0.0.0.0';
}

/** True when the client expects a JSON response. */
function wants_json(): bool
{
    $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
    $xrw = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
    return str_contains($accept, 'application/json') || $xrw === 'xmlhttprequest';
}

/** Send a JSON response and stop. */
function json_response(array $data, int $status = 200, array $headers = []): never
{
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('X-Content-Type-Options: nosniff');
        foreach ($headers as $name => $value) {
            header($name . ': ' . $value);
        }
    }
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

/** Structured API error: {"success":false,"message":...,"error":{"code":...,"message":...,"details":{...}}} */
function json_error(string $code, string $message, int $status = 422, array $details = [], array $headers = []): never
{
    json_response([
        'success' => false,
        'message' => $message,
        'error'   => [
            'code'    => $code,
            'message' => $message,
            'details' => (object) $details,
        ],
    ], $status, $headers);
}

/** Redirect to a local path and stop. */
function redirect(string $path, int $status = 302): never
{
    if (!headers_sent()) {
        header('Location: ' . $path, true, $status);
        header('Cache-Control: no-store');
    }
    exit;
}

/** Log an application error to logs/app.log (never displayed to users). */
function log_app_error(string $message, array $context = []): void
{
    $suffix = $context ? ' ' . json_encode($context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '';
    error_log('[app] ' . $message . $suffix);
}

/** Current UTC timestamp in MySQL DATETIME format. */
function now_utc(): string
{
    return gmdate('Y-m-d H:i:s');
}

/** Truncated User-Agent header. */
function user_agent(): string
{
    return mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500);
}

/** True when $tz is a valid IANA timezone identifier. */
function is_valid_timezone(string $tz): bool
{
    static $valid = null;
    if ($tz === '' || strlen($tz) > 64) {
        return false;
    }
    if ($valid === null) {
        $valid = array_flip(DateTimeZone::listIdentifiers());
    }
    return isset($valid[$tz]);
}

/** Combine a local date + time + IANA timezone into a UTC ISO-8601 instant (e.g. 2027-01-09T13:30:00Z). */
function to_utc_iso(string $date, string $time, string $timezone): ?string
{
    try {
        $local = new DateTimeImmutable($date . ' ' . $time, new DateTimeZone($timezone));
        return $local->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    } catch (Throwable) {
        return null;
    }
}

/** Format a date + time + IANA timezone for display, e.g. "Sat, 9 Jan 2027 · 7:00 PM IST". */
function format_session_display(string $date, string $time, string $timezone, string $format = 'D, j M Y · g:i A T'): string
{
    try {
        return (new DateTimeImmutable($date . ' ' . $time, new DateTimeZone($timezone)))->format($format);
    } catch (Throwable) {
        return trim($date . ' ' . $time);
    }
}

/**
 * Sliding-window per-IP rate limiter stored in MySQL.
 *
 * @return array{allowed:bool,remaining:int,retry_after:int,limit:int}
 */
function rate_limit_hit(string $bucket, string $ip, int $max, int $windowSeconds): array
{
    try {
        $pdo = db();
        $now = time();
        $cutoff = gmdate('Y-m-d H:i:s', $now - $windowSeconds);

        $pdo->prepare('DELETE FROM rate_limits WHERE bucket = ? AND ip_address = ? AND created_at < ?')
            ->execute([$bucket, $ip, $cutoff]);

        $pdo->prepare('INSERT INTO rate_limits (bucket, ip_address, created_at) VALUES (?, ?, ?)')
            ->execute([$bucket, $ip, gmdate('Y-m-d H:i:s', $now)]);

        $stmt = $pdo->prepare('SELECT COUNT(*) AS c, MIN(created_at) AS oldest FROM rate_limits WHERE bucket = ? AND ip_address = ? AND created_at >= ?');
        $stmt->execute([$bucket, $ip, $cutoff]);
        $row = $stmt->fetch() ?: ['c' => 0, 'oldest' => null];
        $count = (int) $row['c'];
        $allowed = $count <= $max;
        $retryAfter = 0;
        if (!$allowed && $row['oldest']) {
            $retryAfter = max(1, (strtotime($row['oldest'] . ' UTC') + $windowSeconds) - $now);
        }
        return [
            'allowed'     => $allowed,
            'remaining'   => max(0, $max - $count),
            'retry_after' => $retryAfter,
            'limit'       => $max,
        ];
    } catch (Throwable $e) {
        log_app_error('rate_limit_hit db error', ['bucket' => $bucket, 'error' => $e->getMessage()]);
        return [
            'allowed'     => true,
            'remaining'   => $max,
            'retry_after' => 0,
            'limit'       => $max,
        ];
    }
}

/** Read a trimmed string from an input array (POST/GET). */
function input_str(array $source, string $key, int $maxLength = 500): string
{
    $v = $source[$key] ?? '';
    if (!is_string($v)) {
        return '';
    }
    $v = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $v) ?? '');
    return mb_substr($v, 0, $maxLength);
}

/** Read an integer from an input array, or null when absent/invalid. */
function input_int(array $source, string $key): ?int
{
    $v = $source[$key] ?? null;
    if (is_int($v)) {
        return $v;
    }
    if (is_string($v) && preg_match('/^-?\d{1,10}$/', trim($v))) {
        return (int) trim($v);
    }
    return null;
}

/** Read a finite float from an input array, or null. */
function input_float(array $source, string $key): ?float
{
    $v = $source[$key] ?? null;
    if (is_int($v) || is_float($v)) {
        $f = (float) $v;
        return is_finite($f) ? $f : null;
    }
    if (is_string($v) && preg_match('/^-?\d{1,3}(\.\d+)?$/', trim($v))) {
        return (float) trim($v);
    }
    return null;
}

/** Pagination math for admin lists. */
function paginate(int $total, int $page, int $perPage = 20): array
{
    $pages = max(1, (int) ceil($total / $perPage));
    $page = max(1, min($page, $pages));
    return [
        'page'     => $page,
        'pages'    => $pages,
        'per_page' => $perPage,
        'offset'   => ($page - 1) * $perPage,
        'total'    => $total,
    ];
}

/** Canonical country key used in the database: India | USA | Canada. */
function canonical_country(?string $value): ?string
{
    $v = strtolower(trim((string) $value));
    return match ($v) {
        'india', 'in' => 'India',
        'usa', 'us', 'united states', 'united states of america', 'u.s.', 'u.s.a.' => 'USA',
        'canada', 'ca' => 'Canada',
        default => null,
    };
}

/** ISO-3166 alpha-2 code for a canonical country key. */
function country_code_for(string $country): string
{
    return match ($country) {
        'India' => 'IN',
        'USA'   => 'US',
        'Canada'=> 'CA',
        default => '',
    };
}

/** Canonical country key for an ISO-3166 alpha-2 code. */
function country_for_code(string $code): ?string
{
    return match (strtoupper($code)) {
        'IN' => 'India',
        'US' => 'USA',
        'CA' => 'Canada',
        default => null,
    };
}

/** Display label for a canonical country key. */
function country_label(string $country): string
{
    return $country === 'USA' ? 'United States' : $country;
}

/** Phone dial code for a canonical country key. */
function phone_code_for(string $country): string
{
    return $country === 'India' ? '+91' : '+1';
}

/**
 * Small cURL JSON helper for server-to-server calls (no redirects, TLS verified, hard timeouts).
 *
 * @return array{ok:bool,status:int,body:?array,error:?string,raw:string}
 */
function http_json_request(
    string $method,
    string $url,
    ?array $jsonBody = null,
    array $headers = [],
    ?string $formBody = null,
    int $timeout = 10,
    int $connectTimeout = 5
): array {
    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => strtoupper($method),
        CURLOPT_CONNECTTIMEOUT => max(1, $connectTimeout),
        CURLOPT_TIMEOUT        => max(1, $timeout),
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_HTTPHEADER     => array_merge(['Accept: application/json'], $headers),
    ];
    if ($jsonBody !== null) {
        $opts[CURLOPT_POSTFIELDS] = json_encode($jsonBody, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $opts[CURLOPT_HTTPHEADER][] = 'Content-Type: application/json';
    } elseif ($formBody !== null) {
        $opts[CURLOPT_POSTFIELDS] = $formBody;
        $opts[CURLOPT_HTTPHEADER][] = 'Content-Type: application/x-www-form-urlencoded';
    }
    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    $errno = curl_errno($ch);
    $err = curl_error($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);

    if ($errno !== 0 || $raw === false) {
        return ['ok' => false, 'status' => 0, 'body' => null, 'error' => $err !== '' ? $err : 'HTTP request failed', 'raw' => ''];
    }
    $decoded = json_decode((string) $raw, true);
    if (!is_array($decoded)) {
        return ['ok' => false, 'status' => $status, 'body' => null, 'error' => 'Invalid JSON response (HTTP ' . $status . ')', 'raw' => mb_substr((string) $raw, 0, 500)];
    }
    return ['ok' => $status >= 200 && $status < 300, 'status' => $status, 'body' => $decoded, 'error' => null, 'raw' => (string) $raw];
}

/** Shape a masterclass_sessions row for the public API / page (includes a UTC instant for local-time rendering). */
function format_session_payload(array $row): array
{
    $startsUtc = to_utc_iso((string) $row['session_date'], (string) $row['start_time'], (string) $row['timezone']);
    return [
        'id'             => (int) $row['id'],
        'country_code'   => (string) $row['country_code'],
        'country'        => (string) $row['country'],
        'region'         => (string) ($row['region'] ?? ''),
        'title'          => (string) $row['title'],
        'session_date'   => (string) $row['session_date'],
        'start_time'     => (string) $row['start_time'],
        'timezone'       => (string) $row['timezone'],
        'starts_at_utc'  => $startsUtc,
        'display'        => format_session_display((string) $row['session_date'], (string) $row['start_time'], (string) $row['timezone']),
        'display_date'   => format_session_display((string) $row['session_date'], (string) $row['start_time'], (string) $row['timezone'], 'D, j M Y'),
        'display_date_long' => format_session_display((string) $row['session_date'], (string) $row['start_time'], (string) $row['timezone'], 'l, j F Y'),
        'display_time'   => format_session_display((string) $row['session_date'], (string) $row['start_time'], (string) $row['timezone'], 'g:i A T'),
        'sort_order'     => (int) $row['sort_order'],
    ];
}

/**
 * Active upcoming masterclass sessions grouped by country (India, USA, Canada).
 *
 * @return array<int, array{key:string, country:string, country_code:string, sessions:array<int, array<string,mixed>>}>
 */
function fetch_upcoming_sessions_grouped(bool $includePast = false): array
{
    $sql = 'SELECT id, country_code, country, region, title, session_date, start_time, timezone, is_active, sort_order
            FROM masterclass_sessions WHERE is_active = 1';
    $params = [];
    if (!$includePast) {
        // Coarse SQL pre-filter (one day of overlap for timezone edges); the exact
        // "has not started yet" comparison is done on the UTC instant below.
        $sql .= ' AND session_date >= ?';
        $params[] = gmdate('Y-m-d', strtotime('-1 day'));
    }
    $sql .= ' ORDER BY session_date ASC, start_time ASC, sort_order ASC, id ASC';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $groups = [
        'India'  => ['key' => 'India', 'country' => 'India', 'country_code' => 'IN', 'sessions' => []],
        'USA'    => ['key' => 'USA', 'country' => 'USA', 'country_code' => 'US', 'sessions' => []],
        'Canada' => ['key' => 'Canada', 'country' => 'Canada', 'country_code' => 'CA', 'sessions' => []],
    ];
    $now = time();
    foreach ($rows as $row) {
        $payload = format_session_payload($row);
        if (!$includePast) {
            $startsAt = $payload['starts_at_utc'];
            $startsTs = is_string($startsAt) ? strtotime($startsAt) : false;
            if ($startsTs === false || $startsTs < $now) {
                continue; // already started / ended — not an upcoming session
            }
        }
        $key = $row['country'];
        if (!isset($groups[$key])) {
            $groups[$key] = ['key' => $key, 'country' => $key, 'country_code' => (string) $row['country_code'], 'sessions' => []];
        }
        $groups[$key]['sessions'][] = $payload;
    }
    foreach ($groups as &$g) {
        usort($g['sessions'], static function (array $a, array $b): int {
            return [$a['sort_order'], $a['session_date'], $a['start_time'], $a['id']]
                <=> [$b['sort_order'], $b['session_date'], $b['start_time'], $b['id']];
        });
    }
    unset($g);
    return array_values($groups);
}

/** Allowed IANA timezones per canonical country (used by the public forms). */
function timezones_for_country(string $country): array
{
    return match ($country) {
        'India' => ['Asia/Kolkata'],
        'USA' => [
            'America/New_York', 'America/Chicago', 'America/Denver', 'America/Los_Angeles',
            'America/Phoenix', 'America/Anchorage', 'Pacific/Honolulu',
        ],
        'Canada' => [
            'America/Toronto', 'America/Vancouver', 'America/Edmonton',
            'America/Winnipeg', 'America/Halifax', 'America/St_Johns',
        ],
        default => [],
    };
}

/** Short timezone label, e.g. Asia/Kolkata → IST (as commonly written in India). */
function timezone_abbrev(string $tz): string
{
    $map = [
        'Asia/Kolkata' => 'IST', 'America/New_York' => 'ET', 'America/Chicago' => 'CT', 'America/Denver' => 'MT',
        'America/Los_Angeles' => 'PT', 'America/Phoenix' => 'MST (Arizona)', 'America/Anchorage' => 'AKT',
        'Pacific/Honolulu' => 'HST', 'America/Toronto' => 'ET', 'America/Vancouver' => 'PT', 'America/Edmonton' => 'MT',
        'America/Winnipeg' => 'CT', 'America/Halifax' => 'AT', 'America/St_Johns' => 'NT',
    ];
    return $map[$tz] ?? $tz;
}
