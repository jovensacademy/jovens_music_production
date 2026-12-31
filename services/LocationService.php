<?php
/**
 * Server-side geolocation: reverse geocoding (OpenCage / Nominatim / Google) and
 * IP-based lookup (ipwho.is / ipapi.co / ip-api.com). Results are cached in MySQL
 * to stay well within the providers' rate limits. API keys never leave the server.
 */
declare(strict_types=1);

final class LocationService
{
    /** US state (uppercase name/code accepted) → IANA timezone. */
    private const US_STATE_TZ = [
        'CONNECTICUT' => 'America/New_York', 'CT' => 'America/New_York', 'DELAWARE' => 'America/New_York', 'DE' => 'America/New_York',
        'DISTRICT OF COLUMBIA' => 'America/New_York', 'DC' => 'America/New_York', 'FLORIDA' => 'America/New_York', 'FL' => 'America/New_York',
        'GEORGIA' => 'America/New_York', 'GA' => 'America/New_York', 'INDIANA' => 'America/New_York', 'IN' => 'America/New_York',
        'KENTUCKY' => 'America/New_York', 'KY' => 'America/New_York', 'MAINE' => 'America/New_York', 'ME' => 'America/New_York',
        'MARYLAND' => 'America/New_York', 'MD' => 'America/New_York', 'MASSACHUSETTS' => 'America/New_York', 'MA' => 'America/New_York',
        'MICHIGAN' => 'America/New_York', 'MI' => 'America/New_York', 'NEW HAMPSHIRE' => 'America/New_York', 'NH' => 'America/New_York',
        'NEW JERSEY' => 'America/New_York', 'NJ' => 'America/New_York', 'NEW YORK' => 'America/New_York', 'NY' => 'America/New_York',
        'NORTH CAROLINA' => 'America/New_York', 'NC' => 'America/New_York', 'OHIO' => 'America/New_York', 'OH' => 'America/New_York',
        'PENNSYLVANIA' => 'America/New_York', 'PA' => 'America/New_York', 'RHODE ISLAND' => 'America/New_York', 'RI' => 'America/New_York',
        'SOUTH CAROLINA' => 'America/New_York', 'SC' => 'America/New_York', 'VERMONT' => 'America/New_York', 'VT' => 'America/New_York',
        'VIRGINIA' => 'America/New_York', 'VA' => 'America/New_York', 'WEST VIRGINIA' => 'America/New_York', 'WV' => 'America/New_York',
        'ALABAMA' => 'America/Chicago', 'AL' => 'America/Chicago', 'ARKANSAS' => 'America/Chicago', 'AR' => 'America/Chicago',
        'ILLINOIS' => 'America/Chicago', 'IL' => 'America/Chicago', 'IOWA' => 'America/Chicago', 'IA' => 'America/Chicago',
        'KANSAS' => 'America/Chicago', 'KS' => 'America/Chicago', 'LOUISIANA' => 'America/Chicago', 'LA' => 'America/Chicago',
        'MINNESOTA' => 'America/Chicago', 'MN' => 'America/Chicago', 'MISSISSIPPI' => 'America/Chicago', 'MS' => 'America/Chicago',
        'MISSOURI' => 'America/Chicago', 'MO' => 'America/Chicago', 'NEBRASKA' => 'America/Chicago', 'NE' => 'America/Chicago',
        'NORTH DAKOTA' => 'America/Chicago', 'ND' => 'America/Chicago', 'OKLAHOMA' => 'America/Chicago', 'OK' => 'America/Chicago',
        'SOUTH DAKOTA' => 'America/Chicago', 'SD' => 'America/Chicago', 'TENNESSEE' => 'America/Chicago', 'TN' => 'America/Chicago',
        'TEXAS' => 'America/Chicago', 'TX' => 'America/Chicago', 'WISCONSIN' => 'America/Chicago', 'WI' => 'America/Chicago',
        'ARIZONA' => 'America/Phoenix', 'AZ' => 'America/Phoenix', 'COLORADO' => 'America/Denver', 'CO' => 'America/Denver',
        'IDAHO' => 'America/Denver', 'ID' => 'America/Denver', 'MONTANA' => 'America/Denver', 'MT' => 'America/Denver',
        'NEW MEXICO' => 'America/Denver', 'NM' => 'America/Denver', 'UTAH' => 'America/Denver', 'UT' => 'America/Denver',
        'WYOMING' => 'America/Denver', 'WY' => 'America/Denver', 'CALIFORNIA' => 'America/Los_Angeles', 'CA' => 'America/Los_Angeles',
        'NEVADA' => 'America/Los_Angeles', 'NV' => 'America/Los_Angeles', 'OREGON' => 'America/Los_Angeles', 'OR' => 'America/Los_Angeles',
        'WASHINGTON' => 'America/Los_Angeles', 'WA' => 'America/Los_Angeles', 'ALASKA' => 'America/Anchorage', 'AK' => 'America/Anchorage',
        'HAWAII' => 'Pacific/Honolulu', 'HI' => 'Pacific/Honolulu',
    ];

    /** Canadian province/territory → IANA timezone. */
    private const CA_PROVINCE_TZ = [
        'ALBERTA' => 'America/Edmonton', 'AB' => 'America/Edmonton',
        'BRITISH COLUMBIA' => 'America/Vancouver', 'BC' => 'America/Vancouver',
        'MANITOBA' => 'America/Winnipeg', 'MB' => 'America/Winnipeg',
        'NEW BRUNSWICK' => 'America/Halifax', 'NB' => 'America/Halifax',
        'NEWFOUNDLAND AND LABRADOR' => 'America/St_Johns', 'NL' => 'America/St_Johns',
        'NOVA SCOTIA' => 'America/Halifax', 'NS' => 'America/Halifax',
        'NORTHWEST TERRITORIES' => 'America/Edmonton', 'NT' => 'America/Edmonton',
        'NUNAVUT' => 'America/Winnipeg', 'NU' => 'America/Winnipeg',
        'ONTARIO' => 'America/Toronto', 'ON' => 'America/Toronto',
        'PRINCE EDWARD ISLAND' => 'America/Halifax', 'PE' => 'America/Halifax',
        'QUEBEC' => 'America/Toronto', 'QC' => 'America/Toronto',
        'SASKATCHEWAN' => 'America/Winnipeg', 'SK' => 'America/Winnipeg',
        'YUKON' => 'America/Vancouver', 'YT' => 'America/Vancouver',
    ];

    public static function provider(): string
    {
        $p = strtolower(trim((string) env('GEOCODING_PROVIDER', 'nominatim')));
        return in_array($p, ['opencage', 'nominatim', 'google'], true) ? $p : 'nominatim';
    }

    /**
     * Reverse geocode coordinates.
     *
     * Nominatim is always attempted (the configured provider first, then Nominatim as a
     * safety net). If every provider fails or rate-limits, a valid partial result is
     * inferred from the browser timezone so the form can still auto-fill country/timezone
     * and let the visitor complete state, city and pincode manually — never an error state.
     *
     * @return array{success:bool,data:?array,error:?string,cached:bool,source:string,fallback:bool}
     */
    public static function reverse(float $lat, float $lng, string $hintTimezone = ''): array
    {
        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            return ['success' => false, 'data' => null, 'error' => 'Invalid coordinates.', 'cached' => false, 'source' => 'none', 'fallback' => false];
        }
        $hintTimezone = trim($hintTimezone);
        if (!is_valid_timezone($hintTimezone)) {
            $hintTimezone = '';
        }

        $provider = self::provider();
        $cacheKey = 'rev:' . number_format($lat, 3, '.', '') . ',' . number_format($lng, 3, '.', '');
        $cached = self::cacheGet($cacheKey);
        if ($cached !== null) {
            return ['success' => true, 'data' => $cached, 'error' => null, 'cached' => true, 'source' => $provider, 'fallback' => false];
        }

        // Provider chain: configured provider first, Nominatim always included as the
        // primary open provider, then any keyed provider that is available.
        $chain = [$provider];
        foreach (['nominatim', 'opencage', 'google'] as $candidate) {
            if (!in_array($candidate, $chain, true)) {
                $chain[] = $candidate;
            }
        }
        $errors = [];
        foreach ($chain as $candidate) {
            if ($candidate === 'opencage' && trim((string) env('OPENCAGE_API_KEY', '')) === '') {
                continue;
            }
            if ($candidate === 'google' && trim((string) env('GOOGLE_MAPS_API_KEY', '')) === '') {
                continue;
            }
            try {
                $data = match ($candidate) {
                    'opencage' => self::reverseOpenCage($lat, $lng),
                    'google'   => self::reverseGoogle($lat, $lng),
                    default    => self::reverseNominatim($lat, $lng),
                };
            } catch (Throwable $e) {
                $errors[$candidate] = $e->getMessage();
                log_app_error('reverse geocode exception', ['provider' => $candidate, 'error' => $e->getMessage()]);
                continue;
            }
            if ($data === null) {
                $errors[$candidate] = 'no result';
                continue;
            }
            if (($data['timezone'] ?? '') === '') {
                $data['timezone'] = $hintTimezone !== '' ? $hintTimezone : (self::timezoneFromRegion((string) $data['country_code'], (string) $data['state']) ?? '');
            }
            self::cachePut($cacheKey, $data, env_int('LOCATION_CACHE_REVERSE_TTL', 604800));
            return ['success' => true, 'data' => $data, 'error' => null, 'cached' => false, 'source' => $candidate, 'fallback' => false];
        }

        // Every provider failed (offline, rate limited, or blocked): infer from timezone.
        log_app_error('reverse geocode unavailable; using timezone fallback', ['errors' => $errors, 'hint_timezone' => $hintTimezone]);
        $data = self::timezoneFallback($hintTimezone, $lat, $lng);
        return ['success' => true, 'data' => $data, 'error' => null, 'cached' => false, 'source' => 'timezone_fallback', 'fallback' => true];
    }

    /**
     * IP-based lookup. Local/private/reserved IPs (e.g. 127.0.0.1 / ::1) return an
     * intentionally empty result so the browser can rely on Intl timezone detection.
     *
     * @return array{success:bool,data:array,fallback:bool,empty:bool,error:?string,cached:bool,source:string}
     */
    public static function ip(string $ip): array
    {
        $empty = self::emptyResult();
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return ['success' => true, 'data' => $empty, 'fallback' => true, 'empty' => true, 'error' => null, 'cached' => false, 'source' => 'none'];
        }
        // Local / private / reserved ranges cannot be geolocated.
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return ['success' => true, 'data' => $empty, 'fallback' => true, 'empty' => true, 'error' => null, 'cached' => false, 'source' => 'none'];
        }
        $configured = strtolower(trim((string) env('IP_LOOKUP_PROVIDER', 'ipwhois')));
        $chain = in_array($configured, ['ipwhois', 'ipapi', 'ip-api'], true) ? [$configured] : [];
        foreach (['ipwhois', 'ipapi', 'ip-api'] as $candidate) {
            if (!in_array($candidate, $chain, true)) {
                $chain[] = $candidate;
            }
        }
        $cacheKey = 'ip:' . $ip;
        $cached = self::cacheGet($cacheKey);
        if ($cached !== null) {
            return ['success' => true, 'data' => $cached, 'fallback' => false, 'empty' => false, 'error' => null, 'cached' => true, 'source' => $configured];
        }
        $errors = [];
        foreach ($chain as $candidate) {
            try {
                $data = match ($candidate) {
                    'ipapi'  => self::ipViaIpApi($ip),
                    'ip-api' => self::ipViaIpApiCom($ip),
                    default  => self::ipViaIpWhois($ip),
                };
            } catch (Throwable $e) {
                $errors[$candidate] = $e->getMessage();
                continue;
            }
            if ($data === null || (($data['country_code'] ?? '') === '' && ($data['timezone'] ?? '') === '')) {
                $errors[$candidate] = 'no result';
                continue;
            }
            $data['supported'] = in_array($data['country_code'], ['IN', 'US', 'CA'], true);
            self::cachePut($cacheKey, $data, env_int('LOCATION_CACHE_IP_TTL', 86400));
            return ['success' => true, 'data' => $data, 'fallback' => false, 'empty' => false, 'error' => null, 'cached' => false, 'source' => $candidate];
        }
        log_app_error('ip lookup unavailable', ['errors' => $errors]);
        return ['success' => true, 'data' => $empty, 'fallback' => true, 'empty' => true, 'error' => null, 'cached' => false, 'source' => 'none'];
    }

    /** Empty lookup result used when no provider can answer. */
    private static function emptyResult(): array
    {
        return [
            'country_code' => '', 'country' => '', 'country_key' => null,
            'state' => '', 'city' => '', 'pincode' => '', 'timezone' => '', 'supported' => false,
        ];
    }

    /**
     * Partial result derived only from the browser timezone (country + timezone; the
     * visitor completes state/city/pincode manually). Never cached: it depends on the hint.
     */
    private static function timezoneFallback(string $hintTimezone, float $lat, float $lng): array
    {
        $tz = $hintTimezone;
        if ($tz === '' && $lat >= 6 && $lat <= 38 && $lng >= 67 && $lng <= 98) {
            $tz = 'Asia/Kolkata';
        }
        $inferred = self::countryFromTimezone($tz);
        return [
            'country_code' => $inferred['country_code'],
            'country'      => $inferred['country'],
            'country_key'  => $inferred['country_key'],
            'state'        => '',
            'city'         => '',
            'pincode'      => '',
            'timezone'     => $inferred['timezone'],
            'supported'    => $inferred['country_key'] !== null,
            'partial'      => true,
        ];
    }

    /**
     * Infer the country from an IANA timezone (used when geocoding/IP lookup is unavailable).
     *
     * @return array{country_code:string,country:string,country_key:?string,timezone:string}
     */
    public static function countryFromTimezone(string $timezone): array
    {
        $tz = trim($timezone);
        // Legacy aliases browsers may still report (PHP's identifier list omits the link).
        $aliases = ['Asia/Calcutta' => 'Asia/Kolkata'];
        if (isset($aliases[$tz])) {
            $tz = $aliases[$tz];
        }
        if (!is_valid_timezone($tz)) {
            return ['country_code' => '', 'country' => '', 'country_key' => null, 'timezone' => ''];
        }
        $india = ['Asia/Kolkata', 'Asia/Calcutta'];
        $canada = [
            'America/Toronto', 'America/Montreal', 'America/Vancouver', 'America/Edmonton', 'America/Winnipeg',
            'America/Halifax', 'America/St_Johns', 'America/Regina', 'America/Swift_Current', 'America/Whitehorse',
            'America/Dawson', 'America/Yellowknife', 'America/Inuvik', 'America/Iqaluit', 'America/Moncton',
            'America/Glace_Bay', 'America/Goose_Bay', 'America/Thunder_Bay', 'America/Rainy_River',
            'America/Rankin_Inlet', 'America/Cambridge_Bay', 'America/Creston', 'America/Dawson_Creek',
            'America/Fort_Nelson', 'America/Atikokan', 'America/Blanc-Sablon', 'America/Nipigon',
            'America/Pangnirtung', 'America/Resolute', 'America/Kitchener', 'America/Barrie', 'America/Ojinaga',
            'America/Shiprock',
        ];
        $usa = [
            'America/New_York', 'America/Detroit', 'America/Kentucky/Louisville', 'America/Kentucky/Monticello',
            'America/Indiana/Indianapolis', 'America/Indiana/Vincennes', 'America/Indiana/Winamac',
            'America/Indiana/Marengo', 'America/Indiana/Petersburg', 'America/Indiana/Vevay',
            'America/Indiana/Tell_City', 'America/Indiana/Knox', 'America/Chicago', 'America/Menominee',
            'America/North_Dakota/Center', 'America/North_Dakota/New_Salem', 'America/North_Dakota/Beulah',
            'America/Denver', 'America/Boise', 'America/Phoenix', 'America/Los_Angeles', 'America/Anchorage',
            'America/Juneau', 'America/Sitka', 'America/Metlakatla', 'America/Yakutat', 'America/Nome',
            'America/Adak', 'Pacific/Honolulu', 'America/Puerto_Rico', 'Pacific/Guam', 'Pacific/Saipan',
        ];
        if (in_array($tz, $india, true)) {
            return ['country_code' => 'IN', 'country' => 'India', 'country_key' => 'India', 'timezone' => 'Asia/Kolkata'];
        }
        if (in_array($tz, $canada, true)) {
            return ['country_code' => 'CA', 'country' => 'Canada', 'country_key' => 'Canada', 'timezone' => $tz];
        }
        if (in_array($tz, $usa, true)) {
            return ['country_code' => 'US', 'country' => 'United States', 'country_key' => 'USA', 'timezone' => $tz];
        }
        return ['country_code' => '', 'country' => '', 'country_key' => null, 'timezone' => $tz];
    }

    // ------------------------------------------------------------------
    // Reverse geocoding providers
    // ------------------------------------------------------------------

    private static function reverseOpenCage(float $lat, float $lng): ?array
    {
        $key = trim((string) env('OPENCAGE_API_KEY', ''));
        if ($key === '') {
            return null;
        }
        $base = rtrim((string) env('OPENCAGE_BASE_URL', 'https://api.opencagedata.com'), '/');
        $url = $base . '/geocode/v1/json?q=' . rawurlencode($lat . '+' . $lng) . '&key=' . rawurlencode($key) . '&no_annotations=1&language=en&limit=1';
        $res = http_json_request('GET', $url, null, [], null, env_int('LOCATION_HTTP_TIMEOUT', 8));
        if (!$res['ok'] || empty($res['body']['results'][0])) {
            return null;
        }
        $r = $res['body']['results'][0];
        $c = $r['components'] ?? [];
        $tz = $r['annotations']['timezone']['name'] ?? '';
        return self::shape(
            (string) ($c['country_code'] ?? ''),
            (string) ($c['country'] ?? ''),
            (string) ($c['state'] ?? $c['state_district'] ?? $c['county'] ?? ''),
            (string) ($c['city'] ?? $c['town'] ?? $c['village'] ?? $c['municipality'] ?? $c['hamlet'] ?? $c['county'] ?? ''),
            (string) ($c['postcode'] ?? ''),
            (string) $tz
        );
    }

    private static function reverseNominatim(float $lat, float $lng): ?array
    {
        $base = rtrim((string) env('NOMINATIM_BASE_URL', 'https://nominatim.openstreetmap.org'), '/');
        $ua = (string) env('NOMINATIM_USER_AGENT', 'JovensAcademy/1.0');
        $url = $base . '/reverse?format=jsonv2&lat=' . rawurlencode((string) $lat) . '&lon=' . rawurlencode((string) $lng) . '&zoom=18&addressdetails=1&accept-language=en';
        $res = http_json_request('GET', $url, null, ['User-Agent: ' . $ua], null, env_int('LOCATION_HTTP_TIMEOUT', 8));
        if (!$res['ok'] || !empty($res['body']['error']) || empty($res['body']['address'])) {
            return null;
        }
        $a = $res['body']['address'];
        $cc = strtoupper((string) ($a['country_code'] ?? ''));
        $state = (string) ($a['state'] ?? $a['region'] ?? $a['state_district'] ?? $a['county'] ?? '');
        $city = (string) ($a['city'] ?? $a['town'] ?? $a['village'] ?? $a['municipality'] ?? $a['hamlet'] ?? $a['city_district'] ?? $a['county'] ?? '');
        $pin = (string) ($a['postcode'] ?? '');
        $country = (string) ($a['country'] ?? '');
        // Nominatim does not return a timezone: derive it from the country/region.
        return self::shape($cc, $country, $state, $city, $pin, self::timezoneFromRegion($cc, $state));
    }

    private static function reverseGoogle(float $lat, float $lng): ?array
    {
        $key = trim((string) env('GOOGLE_MAPS_API_KEY', ''));
        if ($key === '') {
            return null;
        }
        $base = rtrim((string) env('GOOGLE_MAPS_BASE_URL', 'https://maps.googleapis.com'), '/');
        $url = $base . '/maps/api/geocode/json?latlng=' . rawurlencode($lat . ',' . $lng) . '&key=' . rawurlencode($key) . '&language=en';
        $res = http_json_request('GET', $url, null, [], null, env_int('LOCATION_HTTP_TIMEOUT', 8));
        if (!$res['ok'] || ($res['body']['status'] ?? '') !== 'OK' || empty($res['body']['results'][0]['address_components'])) {
            return null;
        }
        $cc = '';
        $country = '';
        $state = '';
        $city = '';
        $pin = '';
        foreach ($res['body']['results'][0]['address_components'] as $comp) {
            $types = $comp['types'] ?? [];
            if (in_array('country', $types, true)) {
                $cc = strtoupper((string) ($comp['short_name'] ?? ''));
                $country = (string) ($comp['long_name'] ?? '');
            } elseif (in_array('administrative_area_level_1', $types, true)) {
                $state = (string) ($comp['long_name'] ?? '');
            } elseif (in_array('locality', $types, true) || in_array('postal_town', $types, true) || in_array('sublocality', $types, true)) {
                if ($city === '') {
                    $city = (string) ($comp['long_name'] ?? '');
                }
            } elseif (in_array('postal_code', $types, true)) {
                $pin = (string) ($comp['long_name'] ?? '');
            }
        }
        $tz = '';
        $tzUrl = $base . '/maps/api/timezone/json?location=' . rawurlencode($lat . ',' . $lng) . '&timestamp=' . time() . '&key=' . rawurlencode($key);
        $tzRes = http_json_request('GET', $tzUrl, null, [], null, env_int('LOCATION_HTTP_TIMEOUT', 8));
        if ($tzRes['ok'] && ($tzRes['body']['status'] ?? '') === 'OK') {
            $tz = (string) ($tzRes['body']['timeZoneId'] ?? '');
        }
        return self::shape($cc, $country, $state, $city, $pin, $tz);
    }

    // ------------------------------------------------------------------
    // IP lookup providers
    // ------------------------------------------------------------------

    private static function ipViaIpWhois(string $ip): ?array
    {
        $base = self::ipBase('ipwhois', 'https://ipwho.is');
        $url = $base . '/' . rawurlencode($ip) . '?fields=success,message,country,country_code,region,city,postal,timezone';
        $res = http_json_request('GET', $url, null, [], null, env_int('LOCATION_HTTP_TIMEOUT', 6));
        if (!$res['ok'] || empty($res['body']['success'])) {
            return null;
        }
        $b = $res['body'];
        $tz = is_array($b['timezone'] ?? null) ? (string) ($b['timezone']['id'] ?? '') : (string) ($b['timezone'] ?? '');
        return self::shape((string) ($b['country_code'] ?? ''), (string) ($b['country'] ?? ''), (string) ($b['region'] ?? ''), (string) ($b['city'] ?? ''), (string) ($b['postal'] ?? ''), $tz);
    }

    private static function ipViaIpApi(string $ip): ?array
    {
        $base = self::ipBase('ipapi', 'https://ipapi.co');
        $url = $base . '/' . rawurlencode($ip) . '/json/';
        $res = http_json_request('GET', $url, null, [], null, env_int('LOCATION_HTTP_TIMEOUT', 6));
        if (!$res['ok'] || !empty($res['body']['error'])) {
            return null;
        }
        $b = $res['body'];
        return self::shape((string) ($b['country_code'] ?? ''), (string) ($b['country_name'] ?? ''), (string) ($b['region'] ?? ''), (string) ($b['city'] ?? ''), (string) ($b['postal'] ?? ''), (string) ($b['timezone'] ?? ''));
    }

    private static function ipViaIpApiCom(string $ip): ?array
    {
        $base = self::ipBase('ip-api', 'http://ip-api.com');
        $url = $base . '/json/' . rawurlencode($ip) . '?fields=status,message,country,countryCode,regionName,city,zip,timezone';
        $res = http_json_request('GET', $url, null, [], null, env_int('LOCATION_HTTP_TIMEOUT', 6));
        if (!$res['ok'] || ($res['body']['status'] ?? '') !== 'success') {
            return null;
        }
        $b = $res['body'];
        return self::shape((string) ($b['countryCode'] ?? ''), (string) ($b['country'] ?? ''), (string) ($b['regionName'] ?? ''), (string) ($b['city'] ?? ''), (string) ($b['zip'] ?? ''), (string) ($b['timezone'] ?? ''));
    }

    /** Base URL for an IP provider: the custom override applies only to the configured provider. */
    private static function ipBase(string $provider, string $default): string
    {
        $custom = rtrim(trim((string) env('IP_LOOKUP_BASE_URL', '')), '/');
        $configured = strtolower(trim((string) env('IP_LOOKUP_PROVIDER', 'ipwhois')));
        return ($custom !== '' && $custom !== $default && $provider === $configured) ? $custom : $default;
    }

    // ------------------------------------------------------------------
    // Normalisation + cache
    // ------------------------------------------------------------------

    /** Build the canonical response shape. */
    private static function shape(string $countryCode, string $country, string $state, string $city, string $pincode, string $timezone): array
    {
        $cc = strtoupper(substr(trim($countryCode), 0, 2));
        $canonical = country_for_code($cc);
        $countryName = $canonical !== null ? country_label($canonical) : $country;
        $tz = trim($timezone);
        if (!is_valid_timezone($tz)) {
            $tz = self::timezoneFromRegion($cc, $state) ?? '';
        }
        return [
            'country_code' => $cc,
            'country'      => $countryName,
            'country_key'  => $canonical, // India | USA | Canada | null
            'state'        => trim($state),
            'city'         => trim($city),
            'pincode'      => trim($pincode),
            'timezone'     => $tz,
        ];
    }

    /** Deterministic timezone fallback from country + state/province when a provider does not return one. */
    public static function timezoneFromRegion(string $countryCode, string $state): ?string
    {
        $cc = strtoupper($countryCode);
        $key = strtoupper(trim($state));
        if ($cc === 'IN') {
            return 'Asia/Kolkata';
        }
        if ($cc === 'US') {
            return self::US_STATE_TZ[$key] ?? null;
        }
        if ($cc === 'CA') {
            return self::CA_PROVINCE_TZ[$key] ?? null;
        }
        return null;
    }

    /**
     * Format an IANA timezone into a friendly label like "Eastern Standard Time (EST / GMT-5)"
     * or "India Standard Time (IST / GMT+5:30)".
     */
    public static function describeTimezone(string $timezone): string
    {
        $tz = trim($timezone);
        if (!is_valid_timezone($tz)) {
            return '';
        }
        try {
            $dtz = new DateTimeZone($tz);
            $now = new DateTimeImmutable('now', $dtz);
            $offsetSec = $dtz->getOffset($now);
            $sign = $offsetSec >= 0 ? '+' : '-';
            $abs = abs($offsetSec);
            $hrs = intdiv($abs, 3600);
            $mins = intdiv($abs % 3600, 60);
            $gmt = 'GMT' . $sign . $hrs . ($mins > 0 ? ':' . str_pad((string) $mins, 2, '0', STR_PAD_LEFT) : '');
            $isDst = $now->format('I') === '1';
        } catch (Throwable) {
            return $tz;
        }

        $names = [
            'Asia/Kolkata'        => ['India Standard Time', 'IST', 'India Standard Time', 'IST'],
            'America/New_York'    => ['Eastern Standard Time', 'EST', 'Eastern Daylight Time', 'EDT'],
            'America/Toronto'     => ['Eastern Standard Time', 'EST', 'Eastern Daylight Time', 'EDT'],
            'America/Chicago'     => ['Central Standard Time', 'CST', 'Central Daylight Time', 'CDT'],
            'America/Winnipeg'    => ['Central Standard Time', 'CST', 'Central Daylight Time', 'CDT'],
            'America/Denver'      => ['Mountain Standard Time', 'MST', 'Mountain Daylight Time', 'MDT'],
            'America/Edmonton'    => ['Mountain Standard Time', 'MST', 'Mountain Daylight Time', 'MDT'],
            'America/Phoenix'     => ['Mountain Standard Time', 'MST', 'Mountain Standard Time', 'MST'],
            'America/Los_Angeles' => ['Pacific Standard Time', 'PST', 'Pacific Daylight Time', 'PDT'],
            'America/Vancouver'   => ['Pacific Standard Time', 'PST', 'Pacific Daylight Time', 'PDT'],
            'America/Anchorage'   => ['Alaska Standard Time', 'AKST', 'Alaska Daylight Time', 'AKDT'],
            'Pacific/Honolulu'    => ['Hawaii Standard Time', 'HST', 'Hawaii Standard Time', 'HST'],
            'America/Halifax'     => ['Atlantic Standard Time', 'AST', 'Atlantic Daylight Time', 'ADT'],
            'America/St_Johns'    => ['Newfoundland Standard Time', 'NST', 'Newfoundland Daylight Time', 'NDT'],
        ];

        if (isset($names[$tz])) {
            [$stdName, $stdAbbr, $dstName, $dstAbbr] = $names[$tz];
            $long = $isDst ? $dstName : $stdName;
            $abbr = $isDst ? $dstAbbr : $stdAbbr;
            return "{$long} ({$abbr} / {$gmt})";
        }

        $abbr = $now->format('T');
        $pretty = str_replace('_', ' ', (string) preg_replace('#^[^/]+/#', '', $tz));
        return "{$pretty} ({$abbr} / {$gmt})";
    }

    /**
     * Resolve location + timezone from Country + Pincode / ZIP / Postal Code.
     *
     * @return array{success:bool,data:array,cached:bool,source:string,fallback:bool,empty:bool}
     */
    public static function lookupPostalCode(string $country, string $pincode): array
    {
        $canonical = canonical_country($country) ?? 'India';
        $cc = country_code_for($canonical);
        $raw = trim($pincode);
        $empty = self::emptyResult();

        if ($cc === 'IN') {
            $digits = preg_replace('/\D+/', '', $raw) ?? '';
            if (strlen($digits) !== 6 || $digits[0] === '0') {
                return ['success' => false, 'data' => $empty, 'cached' => false, 'source' => 'none', 'fallback' => false, 'empty' => true];
            }
            $lookupKey = $digits;
            $formattedPin = $digits;
        } elseif ($cc === 'US') {
            if (!preg_match('/^(\d{5})(?:-\d{4})?$/', $raw, $m)) {
                return ['success' => false, 'data' => $empty, 'cached' => false, 'source' => 'none', 'fallback' => false, 'empty' => true];
            }
            $lookupKey = $m[1];
            $formattedPin = $m[1];
        } else { // CA
            $alnum = strtoupper(preg_replace('/[\s-]+/', '', $raw) ?? '');
            if (!preg_match('/^([A-CEGHJ-NPR-TVXY]\d[A-CEGHJ-NPR-TV-Z])(\d[A-CEGHJ-NPR-TV-Z]\d)?$/', $alnum, $m)) {
                return ['success' => false, 'data' => $empty, 'cached' => false, 'source' => 'none', 'fallback' => false, 'empty' => true];
            }
            $lookupKey = $m[1]; // 3-char FSA
            $formattedPin = isset($m[2]) && $m[2] !== '' ? ($m[1] . ' ' . $m[2]) : $m[1];
        }

        $cacheKey = "pin:{$cc}:{$lookupKey}";
        $cached = self::cacheGet($cacheKey);
        if ($cached !== null) {
            $cached['pincode'] = $formattedPin;
            $cached['timezone_label'] = self::describeTimezone((string) ($cached['timezone'] ?? ''));
            $cached['supported'] = true;
            return ['success' => true, 'data' => $cached, 'cached' => true, 'source' => 'cache', 'fallback' => false, 'empty' => false];
        }

        $data = null;
        $source = 'none';
        $timeout = min(4, max(2, env_int('LOCATION_HTTP_TIMEOUT', 4)));

        // 1. Primary postal lookup providers
        if ($cc === 'IN') {
            $res = http_json_request('GET', 'https://api.postalpincode.in/pincode/' . rawurlencode($lookupKey), null, [], null, $timeout, 2);
            if ($res['ok'] && is_array($res['body'][0]['PostOffice'][0] ?? null) && ($res['body'][0]['Status'] ?? '') === 'Success') {
                $po = $res['body'][0]['PostOffice'][0];
                $state = (string) ($po['State'] ?? '');
                $city = (string) ($po['District'] ?? $po['Block'] ?? $po['Name'] ?? '');
                $data = self::shape('IN', 'India', $state, $city, $formattedPin, 'Asia/Kolkata');
                $source = 'postalpincode';
            }
        } else {
            $zCountry = strtolower($cc);
            $res = http_json_request('GET', "https://api.zippopotam.us/{$zCountry}/" . rawurlencode($lookupKey), null, [], null, $timeout, 2);
            if ($res['ok'] && is_array($res['body']['places'][0] ?? null)) {
                $pl = $res['body']['places'][0];
                $state = (string) ($pl['state'] ?? '');
                $stateAbbr = (string) ($pl['state abbreviation'] ?? '');
                $city = (string) ($pl['place name'] ?? '');
                // Strip parenthetical neighborhood suffixes from Canadian FSA place names if overly long
                if ($cc === 'CA' && str_contains($city, '(')) {
                    $city = trim((string) preg_replace('/\s*\(.*$/', '', $city));
                }
                $tz = self::timezoneFromRegion($cc, $state !== '' ? $state : $stateAbbr) ?? '';
                $data = self::shape($cc, country_label($canonical), $state, $city, $formattedPin, $tz);
                $source = 'zippopotam';
            }
        }

        // 2. Nominatim postal search fallback
        if ($data === null) {
            $base = rtrim((string) env('NOMINATIM_BASE_URL', 'https://nominatim.openstreetmap.org'), '/');
            $ua = (string) env('NOMINATIM_USER_AGENT', 'JovensAcademy/1.0');
            $url = $base . '/search?format=jsonv2&postalcode=' . rawurlencode($lookupKey) . '&countrycodes=' . strtolower($cc) . '&addressdetails=1&accept-language=en&limit=1';
            $res = http_json_request('GET', $url, null, ['User-Agent: ' . $ua], null, $timeout, 2);
            if ($res['ok'] && is_array($res['body'][0]['address'] ?? null)) {
                $a = $res['body'][0]['address'];
                $state = (string) ($a['state'] ?? $a['region'] ?? $a['state_district'] ?? '');
                $city = (string) ($a['city'] ?? $a['town'] ?? $a['village'] ?? $a['municipality'] ?? $a['county'] ?? '');
                $tz = self::timezoneFromRegion($cc, $state) ?? '';
                $data = self::shape($cc, country_label($canonical), $state, $city, $formattedPin, $tz);
                $source = 'nominatim';
            }
        }

        if ($data !== null) {
            $data['supported'] = true;
            self::cachePut($cacheKey, $data, env_int('LOCATION_CACHE_REVERSE_TTL', 604800));
            $data['timezone_label'] = self::describeTimezone((string) ($data['timezone'] ?? ''));
            return ['success' => true, 'data' => $data, 'cached' => false, 'source' => $source, 'fallback' => false, 'empty' => false];
        }

        // 3. Deterministic offline prefix fallback so valid postal formats ALWAYS resolve state + timezone
        $fallbackData = self::postalPrefixFallback($cc, $canonical, $lookupKey, $formattedPin);
        $fallbackData['supported'] = true;
        $fallbackData['timezone_label'] = self::describeTimezone((string) ($fallbackData['timezone'] ?? ''));
        return ['success' => true, 'data' => $fallbackData, 'cached' => false, 'source' => 'prefix_fallback', 'fallback' => true, 'empty' => false];
    }

    /** Offline deterministic postal prefix → (state/province, timezone) fallback. */
    private static function postalPrefixFallback(string $cc, string $canonical, string $key, string $formattedPin): array
    {
        if ($cc === 'IN') {
            $p3 = (int) substr($key, 0, 3);
            $p2 = (int) substr($key, 0, 2);
            $state = match (true) {
                $p2 === 11 => 'Delhi',
                $p2 >= 12 && $p2 <= 13 => 'Haryana',
                $p2 >= 14 && $p2 <= 16 => 'Punjab',
                $p2 === 17 => 'Himachal Pradesh',
                $p2 >= 18 && $p2 <= 19 => 'Jammu and Kashmir',
                ($p3 >= 244 && $p3 <= 249) || ($p3 >= 262 && $p3 <= 263) => 'Uttarakhand',
                $p2 >= 20 && $p2 <= 28 => 'Uttar Pradesh',
                $p2 >= 30 && $p2 <= 34 => 'Rajasthan',
                $p2 >= 36 && $p2 <= 39 => 'Gujarat',
                $p3 === 403 => 'Goa',
                $p2 >= 40 && $p2 <= 44 => 'Maharashtra',
                $p2 >= 45 && $p2 <= 48 => 'Madhya Pradesh',
                $p2 === 49 => 'Chhattisgarh',
                $p2 === 50 => 'Telangana',
                $p2 >= 51 && $p2 <= 53 => 'Andhra Pradesh',
                $p2 >= 56 && $p2 <= 59 => 'Karnataka',
                $p3 === 605 => 'Puducherry',
                $p2 >= 60 && $p2 <= 64 => 'Tamil Nadu',
                $p2 >= 67 && $p2 <= 69 => 'Kerala',
                $p2 >= 70 && $p2 <= 74 => 'West Bengal',
                $p2 >= 75 && $p2 <= 77 => 'Odisha',
                $p2 === 78 => 'Assam',
                $p2 >= 81 && $p2 <= 83 => 'Jharkhand',
                $p2 >= 80 && $p2 <= 85 => 'Bihar',
                default => '',
            };
            return self::shape('IN', 'India', $state, '', $formattedPin, 'Asia/Kolkata');
        }

        if ($cc === 'US') {
            $p3 = (int) substr($key, 0, 3);
            [$state, $tz] = match (true) {
                $p3 >= 10 && $p3 <= 27 => ['Massachusetts', 'America/New_York'],
                $p3 >= 28 && $p3 <= 29 => ['Rhode Island', 'America/New_York'],
                $p3 >= 30 && $p3 <= 38 => ['New Hampshire', 'America/New_York'],
                $p3 >= 39 && $p3 <= 49 => ['Maine', 'America/New_York'],
                $p3 >= 50 && $p3 <= 59 => ['Vermont', 'America/New_York'],
                $p3 >= 60 && $p3 <= 69 => ['Connecticut', 'America/New_York'],
                $p3 >= 70 && $p3 <= 89 => ['New Jersey', 'America/New_York'],
                $p3 >= 100 && $p3 <= 149 => ['New York', 'America/New_York'],
                $p3 >= 150 && $p3 <= 196 => ['Pennsylvania', 'America/New_York'],
                $p3 >= 197 && $p3 <= 199 => ['Delaware', 'America/New_York'],
                $p3 >= 200 && $p3 <= 205 => ['District of Columbia', 'America/New_York'],
                $p3 >= 206 && $p3 <= 219 => ['Maryland', 'America/New_York'],
                $p3 >= 220 && $p3 <= 246 => ['Virginia', 'America/New_York'],
                $p3 >= 247 && $p3 <= 268 => ['West Virginia', 'America/New_York'],
                $p3 >= 270 && $p3 <= 289 => ['North Carolina', 'America/New_York'],
                $p3 >= 290 && $p3 <= 299 => ['South Carolina', 'America/New_York'],
                $p3 >= 300 && $p3 <= 319 => ['Georgia', 'America/New_York'],
                $p3 >= 320 && $p3 <= 349 => ['Florida', 'America/New_York'],
                $p3 >= 350 && $p3 <= 369 => ['Alabama', 'America/Chicago'],
                $p3 >= 370 && $p3 <= 385 => ['Tennessee', 'America/Chicago'],
                $p3 >= 386 && $p3 <= 397 => ['Mississippi', 'America/Chicago'],
                $p3 >= 400 && $p3 <= 427 => ['Kentucky', 'America/New_York'],
                $p3 >= 430 && $p3 <= 459 => ['Ohio', 'America/New_York'],
                $p3 >= 460 && $p3 <= 479 => ['Indiana', 'America/New_York'],
                $p3 >= 480 && $p3 <= 499 => ['Michigan', 'America/New_York'],
                $p3 >= 500 && $p3 <= 528 => ['Iowa', 'America/Chicago'],
                $p3 >= 530 && $p3 <= 549 => ['Wisconsin', 'America/Chicago'],
                $p3 >= 550 && $p3 <= 567 => ['Minnesota', 'America/Chicago'],
                $p3 >= 570 && $p3 <= 577 => ['South Dakota', 'America/Chicago'],
                $p3 >= 580 && $p3 <= 588 => ['North Dakota', 'America/Chicago'],
                $p3 >= 590 && $p3 <= 599 => ['Montana', 'America/Denver'],
                $p3 >= 600 && $p3 <= 629 => ['Illinois', 'America/Chicago'],
                $p3 >= 630 && $p3 <= 658 => ['Missouri', 'America/Chicago'],
                $p3 >= 660 && $p3 <= 679 => ['Kansas', 'America/Chicago'],
                $p3 >= 680 && $p3 <= 693 => ['Nebraska', 'America/Chicago'],
                $p3 >= 700 && $p3 <= 714 => ['Louisiana', 'America/Chicago'],
                $p3 >= 716 && $p3 <= 729 => ['Arkansas', 'America/Chicago'],
                $p3 >= 730 && $p3 <= 749 => ['Oklahoma', 'America/Chicago'],
                $p3 >= 750 && $p3 <= 799 => ['Texas', 'America/Chicago'],
                $p3 >= 800 && $p3 <= 816 => ['Colorado', 'America/Denver'],
                $p3 >= 820 && $p3 <= 831 => ['Wyoming', 'America/Denver'],
                $p3 >= 832 && $p3 <= 838 => ['Idaho', 'America/Denver'],
                $p3 >= 840 && $p3 <= 847 => ['Utah', 'America/Denver'],
                $p3 >= 850 && $p3 <= 865 => ['Arizona', 'America/Phoenix'],
                $p3 >= 870 && $p3 <= 884 => ['New Mexico', 'America/Denver'],
                $p3 >= 889 && $p3 <= 898 => ['Nevada', 'America/Los_Angeles'],
                $p3 >= 900 && $p3 <= 961 => ['California', 'America/Los_Angeles'],
                $p3 >= 967 && $p3 <= 968 => ['Hawaii', 'Pacific/Honolulu'],
                $p3 >= 970 && $p3 <= 979 => ['Oregon', 'America/Los_Angeles'],
                $p3 >= 980 && $p3 <= 994 => ['Washington', 'America/Los_Angeles'],
                $p3 >= 995 && $p3 <= 999 => ['Alaska', 'America/Anchorage'],
                default => ['', 'America/New_York'],
            };
            return self::shape('US', 'United States', $state, '', $formattedPin, $tz);
        }

        // Canada FSA first letter
        $first = strtoupper($key[0] ?? '');
        [$prov, $tz] = match ($first) {
            'A' => ['Newfoundland and Labrador', 'America/St_Johns'],
            'B' => ['Nova Scotia', 'America/Halifax'],
            'C' => ['Prince Edward Island', 'America/Halifax'],
            'E' => ['New Brunswick', 'America/Halifax'],
            'G', 'H', 'J' => ['Quebec', 'America/Toronto'],
            'K', 'L', 'M', 'N', 'P' => ['Ontario', 'America/Toronto'],
            'R' => ['Manitoba', 'America/Winnipeg'],
            'S' => ['Saskatchewan', 'America/Winnipeg'],
            'T' => ['Alberta', 'America/Edmonton'],
            'V' => ['British Columbia', 'America/Vancouver'],
            'Y' => ['Yukon', 'America/Vancouver'],
            'X' => ['Northwest Territories', 'America/Edmonton'],
            default => ['', 'America/Toronto'],
        };
        return self::shape('CA', 'Canada', $prov, '', $formattedPin, $tz);
    }

    private static function cacheGet(string $key): ?array
    {
        try {
            $stmt = db()->prepare('SELECT payload FROM location_cache WHERE cache_key = ? AND expires_at > ? LIMIT 1');
            $stmt->execute([$key, now_utc()]);
            $payload = $stmt->fetchColumn();
            if (is_string($payload)) {
                $data = json_decode($payload, true);
                return is_array($data) ? $data : null;
            }
        } catch (Throwable $e) {
            log_app_error('location cache read failed', ['error' => $e->getMessage()]);
        }
        return null;
    }

    private static function cachePut(string $key, array $data, int $ttlSeconds): void
    {
        try {
            $pdo = db();
            $pdo->prepare('DELETE FROM location_cache WHERE expires_at <= ?')->execute([now_utc()]);
            $pdo->prepare(
                'INSERT INTO location_cache (cache_key, payload, expires_at, created_at) VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE payload = VALUES(payload), expires_at = VALUES(expires_at), created_at = VALUES(created_at)'
            )->execute([
                $key,
                json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                gmdate('Y-m-d H:i:s', time() + max(30, $ttlSeconds)),
                now_utc(),
            ]);
        } catch (Throwable $e) {
            log_app_error('location cache write failed', ['error' => $e->getMessage()]);
        }
    }
}
