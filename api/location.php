<?php
/**
 * GET /api/location.php
 *   ?action=reverse&lat=..&lng=..&tz=..  → server-side reverse geocoding (tz = browser timezone hint)
 *   ?action=ip                           → IP-based lookup of the client IP
 *
 * Always answers with a JSON object containing:
 *   success, country_code, country, country_key, state, city, pincode, timezone,
 *   source, cached, fallback, empty, partial, supported
 *
 * Reverse geocoding never surfaces an error state to the visitor: if every provider fails
 * or rate-limits, the response is a valid partial result inferred from the timezone
 * (country + timezone) so the form can auto-fill and let the visitor edit the rest.
 * API keys stay server-side. Results are cached in MySQL. Per-IP rate limited.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    json_error('method_not_allowed', 'Use GET for this endpoint.', 405, [], ['Allow' => 'GET']);
}

$limit = rate_limit_hit(
    'location',
    client_ip(),
    env_int('RATE_LIMIT_LOCATION_MAX', 60),
    env_int('RATE_LIMIT_LOCATION_WINDOW', 60)
);
if (!$limit['allowed']) {
    json_error('rate_limited', 'Too many location requests. Please slow down.', 429, [], ['Retry-After' => (string) $limit['retry_after']]);
}

/** Ensure the canonical keys are always present in the response. */
$respond = static function (array $data, array $meta): never {
    json_response(array_merge([
        'country_code' => '',
        'country'      => '',
        'country_key'  => null,
        'state'        => '',
        'city'         => '',
        'pincode'      => '',
        'timezone'     => '',
        'supported'    => false,
    ], $data, $meta));
};

$action = strtolower(input_str($_GET, 'action', 20));

if ($action === 'reverse') {
    $lat = input_float($_GET, 'lat');
    $lng = input_float($_GET, 'lng') ?? input_float($_GET, 'lon');
    if ($lat === null || $lng === null || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
        json_error('invalid_coordinates', 'Provide valid lat and lng query parameters.', 422);
    }
    $hintTz = input_str($_GET, 'tz', 64);
    $result = LocationService::reverse($lat, $lng, $hintTz);
    $data = is_array($result['data'] ?? null) ? $result['data'] : [];
    if (!isset($data['supported'])) {
        $data['supported'] = in_array((string) ($data['country_code'] ?? ''), ['IN', 'US', 'CA'], true);
    }
    $data['timezone_label'] = LocationService::describeTimezone((string) ($data['timezone'] ?? ''));
    $respond($data, [
        'success'  => (bool) ($result['success'] ?? false),
        // Keep the response free of provider error text: the frontend never shows it.
        'error'    => $result['success'] ? null : 'invalid_coordinates',
        'source'   => (string) ($result['source'] ?? 'none'),
        'cached'   => (bool) ($result['cached'] ?? false),
        'fallback' => (bool) ($result['fallback'] ?? false),
        'empty'    => false,
        'partial'  => (bool) ($data['partial'] ?? false),
    ]);
}

if ($action === 'pincode') {
    $country = input_str($_GET, 'country', 30);
    $pincode = input_str($_GET, 'pincode', 20);
    $result = LocationService::lookupPostalCode($country, $pincode);
    $data = is_array($result['data'] ?? null) ? $result['data'] : [];
    $respond($data, [
        'success'  => (bool) ($result['success'] ?? false),
        'error'    => $result['success'] ? null : 'invalid_pincode',
        'source'   => (string) ($result['source'] ?? 'none'),
        'cached'   => (bool) ($result['cached'] ?? false),
        'fallback' => (bool) ($result['fallback'] ?? false),
        'empty'    => (bool) ($result['empty'] ?? false),
        'partial'  => false,
    ]);
}

if ($action === 'ip') {
    $result = LocationService::ip(client_ip());
    $ipData = is_array($result['data'] ?? null) ? $result['data'] : [];
    $ipData['timezone_label'] = LocationService::describeTimezone((string) ($ipData['timezone'] ?? ''));
    $respond($ipData, [
        'success'  => (bool) ($result['success'] ?? false),
        'error'    => null,
        'source'   => (string) ($result['source'] ?? 'none'),
        'cached'   => (bool) ($result['cached'] ?? false),
        'fallback' => (bool) ($result['fallback'] ?? false),
        'empty'    => (bool) ($result['empty'] ?? false),
        'partial'  => false,
    ]);
}

json_error('invalid_action', 'Unknown action. Use action=reverse, action=pincode or action=ip.', 400);
