<?php
/**
 * Server-side Google Sheets synchronization service via Google Apps Script Web App.
 * Never throws or blocks MySQL submissions.
 */
declare(strict_types=1);

class GoogleSheetsService
{
    public static function syncMasterclassEnquiry(int $enquiryId): bool
    {
        $pdo = getDbConnection();
        $stmt = $pdo->prepare(
            'SELECT me.*, m.title AS masterclass_title, mcs.webinar_date, mcs.webinar_time
             FROM masterclass_enquiries me
             JOIN masterclasses m ON m.id = me.masterclass_id
             LEFT JOIN masterclass_country_schedules mcs ON mcs.id = me.schedule_id
             WHERE me.id = ? LIMIT 1'
        );
        $stmt->execute([$enquiryId]);
        $row = $stmt->fetch();

        if (!$row) {
            return false;
        }

        $payload = [
            'secret'        => env('GOOGLE_APPS_SCRIPT_SECRET', ''),
            'sheet_type'    => 'masterclass',
            'sheet_id'      => env('GOOGLE_SHEETS_MASTERCLASS_ID', ''),
            'unique_key'    => 'MC-' . $row['id'],
            'row'           => [
                'Enquiry ID'                 => (int) $row['id'],
                'Full Name'                  => $row['full_name'],
                'Email'                      => $row['email'],
                'Country Code'               => $row['country_code'],
                'Phone Number'               => $row['phone_number'],
                'Country'                    => $row['country_name'],
                'State'                      => $row['state_name'],
                'City'                       => $row['city_name'],
                'PIN Code'                   => $row['pin_code'],
                'Masterclass Name'           => $row['masterclass_title'],
                'Masterclass Date'           => $row['webinar_date'] ?? $row['preferred_date'] ?? '',
                'Masterclass Time'           => $row['webinar_time'] ?? $row['preferred_time'] ?? '',
                'Browser Timezone'           => $row['browser_timezone'] ?? '',
                'Selected Timezone'          => $row['selected_timezone'],
                'Registration Date'          => $row['created_at'],
                'Registration Status'        => $row['status'],
                'Geolocation Permission Status' => $row['geolocation_permission'],
            ],
        ];

        return self::sendAndLog('masterclass_enquiry', $enquiryId, 'masterclass', $payload, 'masterclass_enquiries');
    }

    public static function syncCourseApplication(int $applicationId): bool
    {
        $pdo = getDbConnection();
        $stmt = $pdo->prepare('SELECT * FROM course_applications WHERE id = ? LIMIT 1');
        $stmt->execute([$applicationId]);
        $row = $stmt->fetch();

        if (!$row) {
            return false;
        }

        $payload = [
            'secret'     => env('GOOGLE_APPS_SCRIPT_SECRET', ''),
            'sheet_type' => 'course',
            'sheet_id'   => env('GOOGLE_SHEETS_COURSE_ID', ''),
            'unique_key' => 'CA-' . $row['id'],
            'row'        => [
                'Application ID'     => (int) $row['id'],
                'Full Name'          => $row['full_name'],
                'Email'              => $row['email'],
                'Phone'              => trim($row['country_code'] . ' ' . $row['phone_number']),
                'Country'            => $row['country_name'],
                'State'              => $row['state_name'],
                'City'               => $row['city_name'],
                'Selected Course'    => $row['selected_course'],
                'Application Date'   => $row['created_at'],
                'Application Status' => $row['status'],
            ],
        ];

        return self::sendAndLog('course_application', $applicationId, 'course', $payload, 'course_applications');
    }

    private static function sendAndLog(
        string $entityType,
        int $entityId,
        string $sheetType,
        array $payload,
        string $tableName
    ): bool {
        $pdo = getDbConnection();
        $url = trim((string) env('GOOGLE_APPS_SCRIPT_URL', ''));
        $jsonPayload = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        // Ensure log row exists
        $pdo->prepare(
            'INSERT INTO google_sheet_sync_logs (entity_type, entity_id, sheet_type, status, request_payload, last_attempt_at)
             VALUES (?, ?, ?, "pending", ?, NOW())
             ON DUPLICATE KEY UPDATE request_payload = VALUES(request_payload), last_attempt_at = NOW()'
        )->execute([$entityType, $entityId, $sheetType, $jsonPayload]);

        if ($url === '') {
            $err = 'GOOGLE_APPS_SCRIPT_URL is not configured in .env';
            self::markFailed($entityType, $entityId, $tableName, $err, '');
            return false;
        }

        if (!function_exists('curl_init')) {
            $err = 'cURL extension is not enabled in PHP';
            self::markFailed($entityType, $entityId, $tableName, $err, '');
            return false;
        }

        try {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $jsonPayload,
                CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_TIMEOUT        => 8,
                CURLOPT_CONNECTTIMEOUT => 4,
            ]);

            $response = curl_exec($ch);
            $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlErr = curl_error($ch);
            curl_close($ch);

            if ($curlErr !== '' || $httpCode < 200 || $httpCode >= 300) {
                $err = $curlErr !== '' ? $curlErr : "HTTP {$httpCode}";
                self::markFailed($entityType, $entityId, $tableName, $err, (string) $response);
                return false;
            }

            $decoded = json_decode((string) $response, true);
            if (is_array($decoded) && isset($decoded['success']) && $decoded['success'] === false) {
                $err = (string) ($decoded['error'] ?? 'Apps Script returned success=false');
                self::markFailed($entityType, $entityId, $tableName, $err, (string) $response);
                return false;
            }

            $pdo->prepare(
                'UPDATE google_sheet_sync_logs
                 SET status = "synced", response_payload = ?, error_message = NULL, last_attempt_at = NOW()
                 WHERE entity_type = ? AND entity_id = ?'
            )->execute([(string) $response, $entityType, $entityId]);

            $pdo->prepare(
                "UPDATE {$tableName} SET google_sheet_sync_status = 'synced', google_sheet_synced_at = NOW() WHERE id = ?"
            )->execute([$entityId]);

            return true;
        } catch (Throwable $e) {
            self::markFailed($entityType, $entityId, $tableName, $e->getMessage(), '');
            return false;
        }
    }

    private static function markFailed(
        string $entityType,
        int $entityId,
        string $tableName,
        string $error,
        string $response
    ): void {
        try {
            $pdo = getDbConnection();
            $pdo->prepare(
                'UPDATE google_sheet_sync_logs
                 SET status = "failed", response_payload = ?, error_message = ?, retry_count = retry_count + 1, last_attempt_at = NOW()
                 WHERE entity_type = ? AND entity_id = ?'
            )->execute([$response, $error, $entityType, $entityId]);

            $pdo->prepare(
                "UPDATE {$tableName} SET google_sheet_sync_status = 'failed' WHERE id = ?"
            )->execute([$entityId]);
        } catch (Throwable $e) {
            logAppError('Failed to record Google Sheet sync failure', ['error' => $e->getMessage()]);
        }
    }
}
