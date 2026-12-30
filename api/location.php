<?php
/**
 * GET /api/location.php
 * - ?action=countries -> returns active countries
 * - ?action=reverse&lat=...&lon=... -> server-side reverse geocoding via Nominatim
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/bootstrap.php';

$action = $_GET['action'] ?? 'countries';

try {
    if ($action === 'reverse') {
        $lat = filter_var($_GET['lat'] ?? '', FILTER_VALIDATE_FLOAT);
        $lon = filter_var($_GET['lon'] ?? '', FILTER_VALIDATE_FLOAT);

        if ($lat === false || $lon === false || $lat < -90 || $lat > 90 || $lon < -180 || $lon > 180) {
            jsonResponse(['success' => false, 'message' => 'Invalid coordinates.'], 400);
        }

        if (!function_exists('curl_init')) {
            jsonResponse(['success' => false, 'message' => 'Server cURL unavailable.'], 500);
        }

        $url = sprintf(
            'https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=%s&lon=%s&addressdetails=1',
            urlencode((string) $lat),
            urlencode((string) $lon)
        );

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 6,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_USERAGENT      => 'JovensAcademyMusicPortal/1.0 (contact@jovensacademy.com)',
        ]);
        $res = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code !== 200 || !$res) {
            jsonResponse(['success' => false, 'message' => 'Reverse geocoding failed.'], 502);
        }

        $data = json_decode($res, true);
        $addr = $data['address'] ?? [];
        $iso2 = strtoupper((string) ($addr['country_code'] ?? ''));

        $city = $addr['city']
            ?? $addr['town']
            ?? $addr['village']
            ?? $addr['suburb']
            ?? $addr['county']
            ?? '';

        $state = $addr['state'] ?? $addr['province'] ?? $addr['region'] ?? '';
        $postcode = $addr['postcode'] ?? '';

        jsonResponse([
            'success'      => true,
            'country_iso2' => $iso2,
            'country'      => $addr['country'] ?? '',
            'state'        => $state,
            'city'         => $city,
            'pin_code'     => $postcode,
        ]);
    }

    $pdo = getDbConnection();
    $countries = $pdo->query(
        'SELECT id, name, iso2, phone_code, default_timezone FROM countries WHERE is_active = 1 ORDER BY id ASC'
    )->fetchAll();

    jsonResponse(['success' => true, 'countries' => $countries]);
} catch (Throwable $e) {
    logAppError('location api error', ['error' => $e->getMessage()]);
    jsonResponse(['success' => false, 'message' => 'Location service error.'], 500);
}
