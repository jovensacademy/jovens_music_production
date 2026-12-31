<?php
/**
 * Google Sheets sync service — supports:
 *   1. Google Apps Script Web App Webhook (`GOOGLE_SHEET_WEBHOOK_URL` + optional
 *      `GOOGLE_SHEET_WEBHOOK_SECRET`) — recommended, zero external SDK or cloud IAM setup.
 *   2. Google Sheets API v4 Service Account fallback (`GOOGLE_SHEET_ID` +
 *      `GOOGLE_SERVICE_ACCOUNT_JSON_PATH` outside web root).
 *
 * Creating a Google Sheet alone is not enough: Google Sheets require either an Apps Script
 * Web App webhook deployed on the sheet (`Extensions → Apps Script`) or a Google Cloud
 * service-account credential shared as Editor on the spreadsheet.
 *
 * Behaviour contract:
 *  - Never deletes or blocks the database record. The row is committed first; this service
 *    only updates google_sheet_sync_status / google_sheet_error and appends to google_sheet_sync_logs.
 *  - When neither webhook nor service account is configured in `.env`, returns immediately
 *    with `skipped => true` (0ms network delay) and leaves the DB row as `pending` so leads
 *    can be synced later from Admin → Settings once the webhook URL is added.
 *  - Never throws to callers.
 *  - Returns ['ok' => bool, 'error' => ?string, 'skipped' => ?bool].
 */
declare(strict_types=1);

final class GoogleSheetsService
{
    public const MASTERCLASS_HEADERS = [
        'Timestamp (UTC)', 'Registration ID', 'Full Name', 'Email', 'Phone Country Code', 'Phone',
        'Country', 'State', 'City', 'Pincode', 'Specialization', 'Masterclass',
        'User Timezone', 'Local Time', 'Latitude', 'Longitude', 'Location Source', 'IP Address', 'Source Page',
    ];

    public const COURSE_HEADERS = [
        'Timestamp (UTC)', 'Application ID', 'Full Name', 'Email', 'Phone', 'Date of Birth',
        'Country', 'Specialization', 'Course Opted For', 'Verification Code',
        'User Timezone', 'Local Time', 'Latitude', 'Longitude', 'Location Source', 'IP Address', 'Source Page',
    ];

    /** Whether the Apps Script Web App webhook URL is configured in .env. */
    public static function hasWebhook(): bool
    {
        return trim((string) env('GOOGLE_SHEET_WEBHOOK_URL', '')) !== '';
    }

    /** Whether the v4 service-account configuration is populated in .env. */
    public static function hasServiceAccount(): bool
    {
        $sheetId = trim((string) env('GOOGLE_SHEET_ID', ''));
        $keyPath = trim((string) env('GOOGLE_SERVICE_ACCOUNT_JSON_PATH', ''));
        return $sheetId !== '' && $sheetId !== 'your-spreadsheet-id' && $keyPath !== '';
    }

    /** Sync one masterclass registration row by id (inline on form submit). */
    public static function syncMasterclass(int $id): array
    {
        return self::sync('masterclass', $id, false);
    }

    /** Sync one course application row by id (inline on form submit). */
    public static function syncCourse(int $id): array
    {
        return self::sync('course', $id, false);
    }

    /** Retry sync for a given enquiry type + id (used by admin retry buttons). */
    public static function retry(string $type, int $id): array
    {
        if (!in_array($type, ['masterclass', 'course'], true)) {
            return ['ok' => false, 'error' => 'Unknown enquiry type.'];
        }
        return self::sync($type, $id, true);
    }

    /** Sync one row: append via webhook (preferred) or Sheets API v4, update status and write a sync log entry. */
    private static function sync(string $type, int $id, bool $isManualRetry = false): array
    {
        $table = $type === 'masterclass' ? 'masterclass_registrations' : 'course_applications';
        try {
            $pdo = db();
            $stmt = $pdo->prepare("SELECT * FROM {$table} WHERE id = ? LIMIT 1");
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            if (!$row) {
                return ['ok' => false, 'error' => 'Record not found.'];
            }
            // Idempotency: a record that already synced successfully is never appended
            // again (prevents duplicate rows when an older failed log entry is retried).
            if ((string) ($row['google_sheet_sync_status'] ?? '') === 'success') {
                return ['ok' => true, 'error' => null, 'skipped' => true];
            }

            // Fast no-op when Google Sheets is not configured yet in .env: never block redirects
            // or spam failed logs during local/unconfigured submissions.
            if (!self::hasWebhook() && !self::hasServiceAccount()) {
                $msg = 'Google Sheets webhook is not configured yet (set GOOGLE_SHEET_WEBHOOK_URL in .env).';
                if ($isManualRetry) {
                    $pdo->prepare("UPDATE {$table} SET google_sheet_error = ? WHERE id = ?")
                        ->execute([$msg, $id]);
                }
                return ['ok' => false, 'error' => $msg, 'skipped' => true];
            }

            $sessionLabel = '';
            if ($type === 'masterclass') {
                $sessionStmt = $pdo->prepare('SELECT title, session_date, start_time, timezone, region FROM masterclass_sessions WHERE id = ?');
                $sessionStmt->execute([(int) $row['masterclass_session_id']]);
                $session = $sessionStmt->fetch() ?: [];
                $sessionLabel = trim(implode(' · ', array_filter([
                    $session['title'] ?? '',
                    isset($session['session_date']) ? $session['session_date'] . ' ' . $session['start_time'] . ' (' . $session['timezone'] . ')' : '',
                    $session['region'] ?? '',
                ])));
            }

            if (self::hasWebhook()) {
                $payload = $type === 'masterclass'
                    ? build_masterclass_webhook_payload($row, $sessionLabel)
                    : build_course_webhook_payload($row);
                $res = post_google_sheet_webhook($payload);
                $result = ['ok' => $res['ok'], 'error' => $res['error']];
            } else {
                if ($type === 'masterclass') {
                    $values = [
                        gmdate('c'),
                        (string) $row['id'],
                        $row['full_name'],
                        $row['email'],
                        $row['phone_country_code'],
                        $row['phone'],
                        $row['country'],
                        $row['state'],
                        $row['city'],
                        $row['pincode'],
                        $row['specialization'],
                        $sessionLabel,
                        $row['timezone'],
                        $row['local_time'],
                        $row['latitude'] ?? '',
                        $row['longitude'] ?? '',
                        $row['location_source'],
                        $row['ip_address'],
                        '/music/masterclass-register.php',
                    ];
                    $tab = (string) env('GOOGLE_SHEET_MASTERCLASS_TAB', 'Free Webinar Enquiry');
                    $headers = self::MASTERCLASS_HEADERS;
                } else {
                    $values = [
                        gmdate('c'),
                        (string) $row['id'],
                        $row['full_name'],
                        $row['email'],
                        $row['phone'],
                        $row['dob'],
                        $row['country'],
                        $row['specialization'],
                        $row['course_opted'],
                        $row['verification_code'],
                        $row['timezone'],
                        $row['local_time'],
                        $row['latitude'] ?? '',
                        $row['longitude'] ?? '',
                        $row['location_source'],
                        $row['ip_address'],
                        '/music/course-application.php',
                    ];
                    $tab = (string) env('GOOGLE_SHEET_COURSE_TAB', 'Music Production Enquiries');
                    $headers = self::COURSE_HEADERS;
                }
                $result = self::appendRow($tab, $headers, $values);
            }

            $status = $result['ok'] ? 'success' : 'failed';
            $error = $result['ok'] ? null : mb_substr((string) $result['error'], 0, 2000);

            $pdo->prepare("UPDATE {$table} SET google_sheet_sync_status = ?, google_sheet_error = ? WHERE id = ?")
                ->execute([$status, $error, $id]);
            $pdo->prepare('INSERT INTO google_sheet_sync_logs (enquiry_type, enquiry_id, status, error_message, attempted_at) VALUES (?, ?, ?, ?, ?)')
                ->execute([$type, $id, $status, $error, now_utc()]);

            if (!$result['ok']) {
                log_app_error('google sheets sync failed', ['type' => $type, 'id' => $id, 'error' => $error]);
            }
            return ['ok' => $result['ok'], 'error' => $error];
        } catch (Throwable $e) {
            $msg = 'Sync error: ' . $e->getMessage();
            log_app_error('google sheets sync exception', ['type' => $type, 'id' => $id, 'error' => $e->getMessage()]);
            try {
                db()->prepare("UPDATE {$table} SET google_sheet_sync_status = 'failed', google_sheet_error = ? WHERE id = ?")
                    ->execute([mb_substr($msg, 0, 2000), $id]);
                db()->prepare('INSERT INTO google_sheet_sync_logs (enquiry_type, enquiry_id, status, error_message, attempted_at) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$type, $id, 'failed', mb_substr($msg, 0, 2000), now_utc()]);
            } catch (Throwable) {
                // Logging failure must never break the request.
            }
            return ['ok' => false, 'error' => $msg];
        }
    }

    /**
     * Append one row to a tab (creates the header row when the tab is empty).
     *
     * @return array{ok:bool,error:?string}
     */
    private static function appendRow(string $tab, array $headers, array $values): array
    {
        $config = self::config();
        if (!$config['ok']) {
            return ['ok' => false, 'error' => $config['error']];
        }
        $token = self::accessToken($config);
        if (!$token['ok']) {
            return ['ok' => false, 'error' => $token['error']];
        }
        $sheetId = $config['sheet_id'];
        $apiBase = rtrim((string) env('GOOGLE_SHEETS_API_BASE', 'https://sheets.googleapis.com'), '/');
        $timeout = max(3, env_int('GOOGLE_HTTP_TIMEOUT', 15));
        $tabRef = "'" . str_replace("'", "''", $tab) . "'";

        // 1. Verify tab exists and whether a header row is already present.
        $metaUrl = $apiBase . '/v4/spreadsheets/' . rawurlencode($sheetId) . '?fields=sheets.properties.title';
        $meta = http_json_request('GET', $metaUrl, null, ['Authorization: Bearer ' . $token['token']], null, $timeout);
        if (!$meta['ok']) {
            return ['ok' => false, 'error' => 'Google Sheets metadata request failed: ' . self::apiError($meta)];
        }
        $tabExists = false;
        foreach (($meta['body']['sheets'] ?? []) as $sheet) {
            if (($sheet['properties']['title'] ?? null) === $tab) {
                $tabExists = true;
                break;
            }
        }
        if (!$tabExists) {
            return ['ok' => false, 'error' => "Tab \"{$tab}\" was not found in the Google Sheet. Create the tab and share the sheet with the service account."];
        }

        $headUrl = $apiBase . '/v4/spreadsheets/' . rawurlencode($sheetId) . '/values/' . rawurlencode($tabRef . '!A1:A1');
        $head = http_json_request('GET', $headUrl, null, ['Authorization: Bearer ' . $token['token']], null, $timeout);
        if (!$head['ok']) {
            return ['ok' => false, 'error' => 'Google Sheets header check failed: ' . self::apiError($head)];
        }
        if (empty($head['body']['values'])) {
            $headerResult = self::appendValues($apiBase, $sheetId, $tabRef, [$headers], $token['token'], $timeout);
            if (!$headerResult['ok']) {
                return $headerResult;
            }
        }

        // 2. Append the data row.
        return self::appendValues($apiBase, $sheetId, $tabRef, [$values], $token['token'], $timeout);
    }

    /** @return array{ok:bool,error:?string} */
    private static function appendValues(string $apiBase, string $sheetId, string $tabRef, array $rows, string $token, int $timeout): array
    {
        $url = $apiBase . '/v4/spreadsheets/' . rawurlencode($sheetId) . '/values/' . rawurlencode($tabRef . '!A1')
            . ':append?valueInputOption=USER_ENTERED&insertDataOption=INSERT_ROWS';
        $res = http_json_request('POST', $url, ['values' => $rows], ['Authorization: Bearer ' . $token], null, $timeout);
        if (!$res['ok']) {
            return ['ok' => false, 'error' => 'Google Sheets append failed: ' . self::apiError($res)];
        }
        return ['ok' => true, 'error' => null];
    }

    /** Extract a readable error message from a Google API response. */
    private static function apiError(array $res): string
    {
        $msg = $res['body']['error']['message'] ?? null;
        if (is_string($msg) && $msg !== '') {
            return $msg . ' (HTTP ' . $res['status'] . ')';
        }
        if (!empty($res['error'])) {
            return (string) $res['error'];
        }
        return 'HTTP ' . (int) $res['status'];
    }

    /**
     * Validate configuration and load the service account key (must live outside the web root).
     *
     * @return array{ok:bool,error:?string,sheet_id?:string,client_email?:string,private_key?:string,key_path?:string}
     */
    private static function config(): array
    {
        $sheetId = trim((string) env('GOOGLE_SHEET_ID', ''));
        $keyPathRaw = trim((string) env('GOOGLE_SERVICE_ACCOUNT_JSON_PATH', ''));
        if ($sheetId === '') {
            return ['ok' => false, 'error' => 'Google Sheets is not configured: GOOGLE_SHEET_ID is missing.'];
        }
        if ($keyPathRaw === '') {
            return ['ok' => false, 'error' => 'Google Sheets is not configured: GOOGLE_SERVICE_ACCOUNT_JSON_PATH is missing.'];
        }
        $keyPath = preg_match('/^([A-Za-z]:[\\\\\\/]|\/)/', $keyPathRaw)
            ? $keyPathRaw
            : BASE_PATH . DIRECTORY_SEPARATOR . $keyPathRaw;
        $real = realpath($keyPath);
        if ($real === false || !is_file($real) || !is_readable($real)) {
            return ['ok' => false, 'error' => 'Google Sheets is not configured: service account JSON file was not found or is not readable.'];
        }
        $rootReal = realpath(BASE_PATH);
        if ($rootReal !== false) {
            $rootNorm = rtrim(str_replace('\\', '/', $rootReal), '/') . '/';
            $keyNorm = str_replace('\\', '/', $real);
            if (str_starts_with(strtolower($keyNorm), strtolower($rootNorm))) {
                return ['ok' => false, 'error' => 'Service account JSON must be stored outside the public web root (GOOGLE_SERVICE_ACCOUNT_JSON_PATH).'];
            }
        }
        $json = json_decode((string) file_get_contents($real), true);
        if (!is_array($json) || empty($json['client_email']) || empty($json['private_key'])) {
            return ['ok' => false, 'error' => 'Service account JSON is invalid (client_email / private_key missing).'];
        }
        return [
            'ok'           => true,
            'error'        => null,
            'sheet_id'     => $sheetId,
            'client_email' => (string) $json['client_email'],
            'private_key'  => (string) $json['private_key'],
            'key_path'     => $real,
        ];
    }

    /**
     * Obtain a short-lived OAuth2 access token via the service account JWT grant.
     *
     * @return array{ok:bool,error:?string,token?:string}
     */
    private static function accessToken(array $config): array
    {
        $tokenUrl = (string) env('GOOGLE_OAUTH_TOKEN_URL', 'https://oauth2.googleapis.com/token');
        $now = time();
        $header = self::b64url(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claims = self::b64url(json_encode([
            'iss'   => $config['client_email'],
            'scope' => 'https://www.googleapis.com/auth/spreadsheets',
            'aud'   => $tokenUrl,
            'iat'   => $now - 30,
            'exp'   => $now + 3600,
        ]));
        $signingInput = $header . '.' . $claims;
        $signature = '';
        $key = openssl_pkey_get_private($config['private_key']);
        if ($key === false || !openssl_sign($signingInput, $signature, $key, OPENSSL_ALGO_SHA256)) {
            return ['ok' => false, 'error' => 'Unable to sign the Google service account JWT (check the private key).'];
        }
        $jwt = $signingInput . '.' . self::b64url($signature);
        $res = http_json_request(
            'POST',
            $tokenUrl,
            null,
            [],
            http_build_query([
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion'  => $jwt,
            ]),
            max(3, env_int('GOOGLE_HTTP_TIMEOUT', 15))
        );
        if (!$res['ok'] || empty($res['body']['access_token'])) {
            $detail = $res['body']['error_description'] ?? $res['body']['error'] ?? self::apiError($res);
            return ['ok' => false, 'error' => 'Google OAuth token request failed: ' . (is_string($detail) ? $detail : 'unknown error')];
        }
        return ['ok' => true, 'error' => null, 'token' => (string) $res['body']['access_token']];
    }

    /**
     * Connectivity check for the admin "System health" panel.
     *
     * @return array{configured:bool,connected:bool,mode:string,message:string}
     */
    public static function health(): array
    {
        if (self::hasWebhook()) {
            $res = post_google_sheet_webhook(['type' => 'ping'], null, null, 4);
            if ($res['ok']) {
                $sheetTitle = is_string($res['body']['spreadsheet'] ?? null) && $res['body']['spreadsheet'] !== ''
                    ? ' ("' . $res['body']['spreadsheet'] . '")'
                    : '';
                return [
                    'configured' => true,
                    'connected'  => true,
                    'mode'       => 'webhook',
                    'message'    => 'Connected via Google Apps Script Web App webhook' . $sheetTitle . ' (tabs: Masterclass, Course Applications).',
                ];
            }
            return [
                'configured' => true,
                'connected'  => false,
                'mode'       => 'webhook',
                'message'    => 'Webhook check failed: ' . (string) ($res['error'] ?? 'unknown error'),
            ];
        }

        if (!self::hasServiceAccount()) {
            return [
                'configured' => false,
                'connected'  => false,
                'mode'       => 'none',
                'message'    => 'Set GOOGLE_SHEET_WEBHOOK_URL in .env (Apps Script Web App) to auto-sync submissions.',
            ];
        }

        $config = self::config();
        if (!$config['ok']) {
            return ['configured' => false, 'connected' => false, 'mode' => 'service_account', 'message' => (string) $config['error']];
        }
        $token = self::accessToken($config);
        if (!$token['ok']) {
            return ['configured' => true, 'connected' => false, 'mode' => 'service_account', 'message' => (string) $token['error']];
        }
        $apiBase = rtrim((string) env('GOOGLE_SHEETS_API_BASE', 'https://sheets.googleapis.com'), '/');
        $url = $apiBase . '/v4/spreadsheets/' . rawurlencode($config['sheet_id']) . '?fields=properties.title,sheets.properties.title';
        $res = http_json_request('GET', $url, null, ['Authorization: Bearer ' . $token['token']], null, max(3, env_int('GOOGLE_HTTP_TIMEOUT', 15)));
        if (!$res['ok']) {
            return ['configured' => true, 'connected' => false, 'mode' => 'service_account', 'message' => 'Spreadsheet check failed: ' . self::apiError($res)];
        }
        $title = (string) ($res['body']['properties']['title'] ?? 'Untitled');
        $tabs = [];
        foreach (($res['body']['sheets'] ?? []) as $sheet) {
            $tabs[] = (string) ($sheet['properties']['title'] ?? '');
        }
        $masterTab = (string) env('GOOGLE_SHEET_MASTERCLASS_TAB', 'Free Webinar Enquiry');
        $courseTab = (string) env('GOOGLE_SHEET_COURSE_TAB', 'Music Production Enquiries');
        $missing = array_values(array_diff([$masterTab, $courseTab], $tabs));
        if ($missing) {
            return ['configured' => true, 'connected' => false, 'mode' => 'service_account', 'message' => 'Connected to "' . $title . '", but tab(s) missing: ' . implode(', ', $missing) . '.'];
        }
        return ['configured' => true, 'connected' => true, 'mode' => 'service_account', 'message' => 'Connected to "' . $title . '" (tabs: ' . $masterTab . ', ' . $courseTab . ').'];
    }

    private static function b64url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
