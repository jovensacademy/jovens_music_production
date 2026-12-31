<?php
/**
 * Google Sheets Webhook Helper (Google Apps Script Web App).
 *
 * WHY A WEBHOOK OR API CREDENTIAL IS REQUIRED:
 * Creating a Google Sheet alone is NOT enough for PHP to write rows to it — Google Sheets
 * are private documents with no unauthenticated write endpoint. To auto-sync submissions
 * without a Google Cloud Service Account or Composer SDK:
 *   1. Open your Google Sheet → Extensions → Apps Script.
 *   2. Paste the `doPost(e)` script from `tools/google-sheets-webhook.gs` (or SETUP_AND_DEPLOYMENT.md).
 *   3. Click Deploy → New deployment → Type: Web app → Execute as: Me → Who has access: Anyone.
 *   4. Copy the `/exec` Web App URL into `.env` as `GOOGLE_SHEET_WEBHOOK_URL=...`
 *      (and optional `GOOGLE_SHEET_WEBHOOK_SECRET=...`).
 *
 * Contract:
 *   - Uses cURL with short timeouts (3s connect / 5s total) so public form submissions
 *     never hang or fail if Google Sheets is unreachable.
 *   - Follows Google Apps Script's 302 redirect (`script.google.com` → `script.googleusercontent.com`)
 *     using standard POST-to-GET redirect semantics so `doPost(e)` executes and its JSON reply is read.
 *   - Never throws exceptions; logs failures to `logs/app.log`.
 */
declare(strict_types=1);

/**
 * Build the webhook JSON payload for a Masterclass registration (`music/masterclass-register.php`).
 *
 * @param array<string,mixed> $row
 * @return array<string,mixed>
 */
function build_masterclass_webhook_payload(array $row, string $selectedMasterclass): array
{
    $cc = trim((string) ($row['phone_country_code'] ?? ''));
    $rawPhone = trim((string) ($row['phone'] ?? ''));
    $fullPhone = $cc !== '' && !str_starts_with($rawPhone, '+')
        ? trim($cc . ' ' . $rawPhone)
        : $rawPhone;

    return [
        'type'                 => 'masterclass',
        'tab'                  => 'Masterclass',
        'id'                   => isset($row['id']) ? (int) $row['id'] : null,
        'name'                 => (string) ($row['full_name'] ?? ''),
        'email'                => (string) ($row['email'] ?? ''),
        'phone'                => $fullPhone,
        'country'              => country_label((string) ($row['country'] ?? '')),
        'state'                => (string) ($row['state'] ?? ''),
        'city'                 => (string) ($row['city'] ?? ''),
        'pincode'              => (string) ($row['pincode'] ?? ''),
        'specialization'       => (string) ($row['specialization'] ?? ''),
        'selected_masterclass' => $selectedMasterclass,
        'masterclass'          => $selectedMasterclass,
        'timezone'             => (string) ($row['timezone'] ?? ''),
        'created_at'           => (string) ($row['created_at'] ?? now_utc()),
    ];
}

/**
 * Build the webhook JSON payload for a Course application (`music/course-application.php`).
 *
 * @param array<string,mixed> $row
 * @return array<string,mixed>
 */
function build_course_webhook_payload(array $row): array
{
    $course = (string) ($row['course_opted'] ?? $row['course'] ?? '');
    return [
        'type'           => 'course',
        'tab'            => 'Course Applications',
        'id'             => isset($row['id']) ? (int) $row['id'] : null,
        'name'           => (string) ($row['full_name'] ?? ''),
        'email'          => (string) ($row['email'] ?? ''),
        'phone'          => trim((string) ($row['phone'] ?? '')),
        'dob'            => (string) ($row['dob'] ?? ''),
        'country'        => country_label((string) ($row['country'] ?? '')),
        'specialization' => (string) ($row['specialization'] ?? ''),
        'course'         => $course,
        'course_opted'   => $course,
        'message'        => (string) ($row['message'] ?? ''),
        'created_at'     => (string) ($row['created_at'] ?? now_utc()),
    ];
}

/**
 * POST a JSON payload to the Google Apps Script Web App webhook.
 *
 * @param array<string,mixed> $payload
 * @return array{ok:bool,skipped:bool,status:int,body:?array,error:?string}
 */
function post_google_sheet_webhook(
    array $payload,
    ?string $webhookUrl = null,
    ?string $secret = null,
    ?int $timeoutSeconds = null
): array {
    $url = trim($webhookUrl ?? (string) env('GOOGLE_SHEET_WEBHOOK_URL', ''));
    if ($url === '') {
        return [
            'ok'      => false,
            'skipped' => true,
            'status'  => 0,
            'body'    => null,
            'error'   => 'GOOGLE_SHEET_WEBHOOK_URL is not configured in .env.',
        ];
    }

    if (!preg_match('#^https://#i', $url) && !preg_match('#^http://(?:127\.0\.0\.1|localhost)(?::\d+)?/#i', $url)) {
        $msg = 'GOOGLE_SHEET_WEBHOOK_URL must be an HTTPS Google Apps Script Web App URL.';
        log_app_error('google sheet webhook invalid url', ['url' => $url]);
        return ['ok' => false, 'skipped' => false, 'status' => 0, 'body' => null, 'error' => $msg];
    }

    $sheetId = trim((string) env('GOOGLE_SHEET_ID', ''));
    if ($sheetId !== '' && $sheetId !== 'your-spreadsheet-id' && !isset($payload['sheet_id'])) {
        $payload['sheet_id'] = $sheetId;
    }

    $webhookSecret = trim($secret ?? (string) env('GOOGLE_SHEET_WEBHOOK_SECRET', ''));
    if ($webhookSecret !== '') {
        // Apps Script doPost(e) does not expose custom HTTP headers, so pass the secret in JSON too.
        $payload['secret'] = $webhookSecret;
    }

    $timeout = max(3, $timeoutSeconds ?? env_int('GOOGLE_SHEET_WEBHOOK_TIMEOUT', 10));
    $connectTimeout = min(3, $timeout);
    $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        return ['ok' => false, 'skipped' => false, 'status' => 0, 'body' => null, 'error' => 'Failed to encode webhook JSON payload.'];
    }

    try {
        $ch = curl_init($url);
        if ($ch === false) {
            return ['ok' => false, 'skipped' => false, 'status' => 0, 'body' => null, 'error' => 'Unable to initialise cURL.'];
        }

        $headers = [
            'Content-Type: application/json; charset=utf-8',
            'Accept: application/json',
        ];
        if ($webhookSecret !== '') {
            $headers[] = 'X-Webhook-Secret: ' . $webhookSecret;
        }

        // Note: CURLOPT_POST (not CURLOPT_CUSTOMREQUEST) ensures cURL follows Apps Script's
        // HTTP 302 redirect to script.googleusercontent.com with a GET request to read the JSON output.
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $json,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 5,
            CURLOPT_CONNECTTIMEOUT => $connectTimeout,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER     => $headers,
        ]);

        $raw = curl_exec($ch);
        $errno = curl_errno($ch);
        $curlErr = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        if ($errno !== 0 || $raw === false) {
            $errMsg = 'Webhook cURL error: ' . ($curlErr !== '' ? $curlErr : 'code ' . $errno);
            log_app_error('google sheet webhook curl failed', [
                'type'  => $payload['type'] ?? 'unknown',
                'id'    => $payload['id'] ?? null,
                'error' => $errMsg,
            ]);
            return ['ok' => false, 'skipped' => false, 'status' => 0, 'body' => null, 'error' => $errMsg];
        }

        $decoded = json_decode((string) $raw, true);
        if ($status < 200 || $status >= 300) {
            $errMsg = 'Webhook returned HTTP ' . $status;
            if (is_array($decoded) && !empty($decoded['error'])) {
                $errMsg .= ': ' . (string) $decoded['error'];
            }
            log_app_error('google sheet webhook http error', [
                'type'   => $payload['type'] ?? 'unknown',
                'id'     => $payload['id'] ?? null,
                'status' => $status,
                'error'  => $errMsg,
            ]);
            return ['ok' => false, 'skipped' => false, 'status' => $status, 'body' => is_array($decoded) ? $decoded : null, 'error' => $errMsg];
        }

        if (!is_array($decoded)) {
            // If the Apps Script deployment requires sign-in ("Only myself" instead of "Anyone"),
            // Google returns an HTML sign-in page with HTTP 200. Detect and explain clearly.
            $snippet = trim(mb_substr(strip_tags((string) $raw), 0, 140));
            $errMsg = str_contains(strtolower((string) $raw), 'accounts.google.com')
                ? 'Apps Script Web App returned a Google sign-in page. Redeploy with "Who has access: Anyone".'
                : 'Apps Script Web App did not return valid JSON' . ($snippet !== '' ? ' (' . $snippet . ')' : '.');
            log_app_error('google sheet webhook invalid json', [
                'type'  => $payload['type'] ?? 'unknown',
                'id'    => $payload['id'] ?? null,
                'error' => $errMsg,
            ]);
            return ['ok' => false, 'skipped' => false, 'status' => $status, 'body' => null, 'error' => $errMsg];
        }

        $scriptOk = ($decoded['ok'] ?? null) === true || ($decoded['status'] ?? '') === 'success';
        if (!$scriptOk) {
            $rawErr = (string) ($decoded['error'] ?? $decoded['message'] ?? 'unknown error');
            if (stripos($rawErr, 'bound to a Google Sheet') !== false) {
                $errMsg = 'Apps Script is standalone (not attached to the Sheet). Open "jovens_music_production" -> Extensions -> Apps Script, paste tools/google-sheets-webhook.gs, deploy as Web App (Anyone), and update GOOGLE_SHEET_WEBHOOK_URL (or set GOOGLE_SHEET_ID in .env with the updated script).';
            } else {
                $errMsg = 'Apps Script error: ' . $rawErr;
            }
            log_app_error('google sheet webhook script error', [
                'type'  => $payload['type'] ?? 'unknown',
                'id'    => $payload['id'] ?? null,
                'error' => $errMsg,
            ]);
            return ['ok' => false, 'skipped' => false, 'status' => $status, 'body' => $decoded, 'error' => $errMsg];
        }

        return ['ok' => true, 'skipped' => false, 'status' => $status, 'body' => $decoded, 'error' => null];
    } catch (Throwable $e) {
        $errMsg = 'Webhook exception: ' . $e->getMessage();
        log_app_error('google sheet webhook exception', ['error' => $e->getMessage()]);
        return ['ok' => false, 'skipped' => false, 'status' => 0, 'body' => null, 'error' => $errMsg];
    }
}
