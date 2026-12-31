<?php
/**
 * Shared handler for public form submissions (masterclass registration + course application).
 *
 * Contract:
 *   POST only → CSRF → honeypot → per-IP rate limit → validation → DB insert (committed)
 *   → session thank-you token → inline Google Sheets sync (failure never loses the row)
 *   → JSON response (fetch) or 303 redirect (plain HTML form post).
 */
declare(strict_types=1);

function submission_form_path(string $type): string
{
    return $type === 'masterclass' ? '/music/masterclass-register.php' : '/music/course-application.php';
}

function submission_thankyou_path(string $type): string
{
    return $type === 'masterclass' ? '/music/thank-you-masterclass.php' : '/music/thank-you-course.php';
}

/** Check once whether `course_applications.message` exists on this database. */
function course_applications_has_message_column(PDO $pdo): bool
{
    static $has = null;
    if ($has !== null) {
        return $has;
    }
    try {
        $stmt = $pdo->query("SHOW COLUMNS FROM course_applications LIKE 'message'");
        $has = (bool) ($stmt && $stmt->fetch());
    } catch (Throwable) {
        $has = false;
    }
    return $has;
}

/** Handle a public form POST. Never returns. */
function process_public_submission(string $type): never
{
    $isJson = wants_json();
    $formPath = submission_form_path($type);

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        if ($isJson) {
            json_error('method_not_allowed', 'Use POST for this endpoint.', 405, [], ['Allow' => 'POST']);
        }
        redirect($formPath, 303);
    }

    // 1. CSRF
    if (!csrf_verify()) {
        if ($isJson) {
            json_error('csrf_failed', 'Your session has expired. Please refresh the page and try again.', 419);
        }
        $_SESSION['form_flash'][$type] = ['errors' => ['_form' => 'Your session has expired. Please refresh the page and try again.'], 'old' => []];
        redirect($formPath . '#form', 303);
    }

    // 2. Honeypot — hidden field must stay empty.
    $honeypot = input_str($_POST, 'website', 200);
    if ($honeypot !== '') {
        log_app_error('honeypot triggered', ['type' => $type, 'ip' => client_ip()]);
        if ($isJson) {
            json_error('spam_detected', 'Submission rejected.', 422);
        }
        redirect($formPath, 303);
    }

    // 3. Per-IP rate limit
    $limit = rate_limit_hit(
        'submit_' . $type,
        client_ip(),
        env_int('RATE_LIMIT_SUBMIT_MAX', 5),
        env_int('RATE_LIMIT_SUBMIT_WINDOW', 600)
    );
    if (!$limit['allowed']) {
        $msg = 'Too many submissions from your connection. Please try again in ' . max(1, (int) ceil($limit['retry_after'] / 60)) . ' minute(s).';
        if ($isJson) {
            json_error('rate_limited', $msg, 429, [], ['Retry-After' => (string) $limit['retry_after']]);
        }
        $_SESSION['form_flash'][$type] = ['errors' => ['_form' => $msg], 'old' => []];
        redirect($formPath . '#form', 303);
    }

    // 4. Validation
    $result = $type === 'masterclass'
        ? validate_masterclass_registration($_POST)
        : validate_course_application($_POST);

    if ($result['errors']) {
        log_app_error('validation failed', ['type' => $type, 'fields' => array_keys($result['errors'])]);
        if ($isJson) {
            json_response([
                'success' => false,
                'message' => 'Please correct the highlighted fields.',
                'error'   => [
                    'code'    => 'validation_failed',
                    'message' => 'Please correct the highlighted fields.',
                    'details' => $result['errors'],
                ],
                'errors'  => $result['errors'],
            ], 422);
        }
        $_SESSION['form_flash'][$type] = ['errors' => $result['errors'], 'old' => $_POST];
        redirect($formPath . '#form', 303);
    }

    $data = $result['data'];
    $ip = client_ip();
    $ua = user_agent();
    $pdo = db();
    $createdAt = now_utc();

    // 5. Persist first (committed) so the lead is safe even if Google Sheets or SMTP is down.
    try {
        $pdo->beginTransaction();
        if ($type === 'masterclass') {
            $stmt = $pdo->prepare(
                'INSERT INTO masterclass_registrations
                    (full_name, email, phone_country_code, phone, country, state, city, pincode, specialization,
                     masterclass_session_id, timezone, local_time, latitude, longitude, location_source, ip_address, user_agent,
                     status, google_sheet_sync_status, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'new\', \'pending\', ?)'
            );
            $stmt->execute([
                $data['full_name'], $data['email'], $data['phone_country_code'], $data['phone'], $data['country'],
                $data['state'], $data['city'], $data['pincode'], $data['specialization'], $data['masterclass_session_id'],
                $data['timezone'], $data['local_time'], $data['latitude'], $data['longitude'], $data['location_source'],
                $ip, $ua, $createdAt,
            ]);
        } else {
            if (course_applications_has_message_column($pdo)) {
                $stmt = $pdo->prepare(
                    'INSERT INTO course_applications
                        (full_name, email, phone, dob, country, specialization, course_opted, message, verification_code,
                         timezone, local_time, latitude, longitude, location_source, ip_address, user_agent,
                         status, google_sheet_sync_status, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'new\', \'pending\', ?)'
                );
                $stmt->execute([
                    $data['full_name'], $data['email'], $data['phone'], $data['dob'], $data['country'],
                    $data['specialization'], $data['course_opted'], $data['message'] !== '' ? $data['message'] : null, $data['verification_code'],
                    $data['timezone'], $data['local_time'], $data['latitude'], $data['longitude'], $data['location_source'],
                    $ip, $ua, $createdAt,
                ]);
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO course_applications
                        (full_name, email, phone, dob, country, specialization, course_opted, verification_code,
                         timezone, local_time, latitude, longitude, location_source, ip_address, user_agent,
                         status, google_sheet_sync_status, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'new\', \'pending\', ?)'
                );
                $stmt->execute([
                    $data['full_name'], $data['email'], $data['phone'], $data['dob'], $data['country'],
                    $data['specialization'], $data['course_opted'], $data['verification_code'],
                    $data['timezone'], $data['local_time'], $data['latitude'], $data['longitude'], $data['location_source'],
                    $ip, $ua, $createdAt,
                ]);
            }
        }
        $id = (int) $pdo->lastInsertId();
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        log_app_error('submission insert failed', ['type' => $type, 'error' => $e->getMessage()]);
        if ($isJson) {
            json_error('server_error', 'We could not save your submission right now. Please try again in a moment.', 500);
        }
        $_SESSION['form_flash'][$type] = ['errors' => ['_form' => 'We could not save your submission right now. Please try again in a moment.'], 'old' => $_POST];
        redirect($formPath . '#form', 303);
    }

    // 6. Google Sheets sync (inline; failure keeps the row and is retryable from the admin panel).
    $sync = $type === 'masterclass' ? GoogleSheetsService::syncMasterclass($id) : GoogleSheetsService::syncCourse($id);

    // 7. Transactional SMTP emails (User confirmation + Admin notification; non-blocking on error).
    $mailResult = ['user_ok' => false, 'admin_ok' => false, 'skipped' => true];
    try {
        $mailResult = MailerService::sendSubmissionEmails($type, $id, $data, $createdAt);
    } catch (Throwable $e) {
        log_app_error('submission mailer unexpected exception', ['type' => $type, 'id' => $id]);
    }

    $redirectUrl = submission_thankyou_path($type);

    if ($isJson) {
        json_response([
            'success'  => true,
            'message'  => $type === 'masterclass'
                ? 'Your masterclass seat is reserved.'
                : 'Your course application has been received.',
            'id'       => $id,
            'redirect' => $redirectUrl,
            'sync'     => ['status' => $sync['ok'] ? 'success' : 'failed'],
            'mail'     => [
                'user'  => $mailResult['user_ok'] ? 'sent' : ($mailResult['skipped'] ? 'skipped' : 'failed'),
                'admin' => $mailResult['admin_ok'] ? 'sent' : ($mailResult['skipped'] ? 'skipped' : 'failed'),
            ],
        ], 201);
    }
    redirect($redirectUrl, 303);
}
