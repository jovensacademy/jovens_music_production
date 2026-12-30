<?php
/**
 * POST /api/course-submit.php
 * Validates, stores in MySQL `course_applications`, and syncs to Google Sheets.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/bootstrap.php';
require_once BASE_PATH . '/services/GoogleSheetsService.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$csrf = $_POST['csrf_token'] ?? '';
if (!verifyCsrfToken($csrf)) {
    jsonResponse(['success' => false, 'message' => 'Security token expired. Please refresh the page and try again.'], 403);
}

if (!empty($_POST['website_url'])) {
    jsonResponse(['success' => false, 'message' => 'Invalid submission.'], 400);
}

if (!checkRateLimit('course_submit_' . getClientIp(), 5, 300)) {
    jsonResponse(['success' => false, 'message' => 'Too many submissions. Please wait a few minutes before trying again.'], 429);
}

$fullName        = sanitizeText($_POST['full_name'] ?? '', 150);
$email           = strtolower(sanitizeText($_POST['email'] ?? '', 180));
$countryId       = (int) ($_POST['country_id'] ?? 0);
$countryCode     = sanitizeText($_POST['country_code'] ?? '', 10);
$phoneNumber     = sanitizeText($_POST['phone_number'] ?? '', 30);
$stateName       = sanitizeText($_POST['state_name'] ?? '', 120);
$cityName        = sanitizeText($_POST['city_name'] ?? '', 120);
$pinCode         = sanitizeText($_POST['pin_code'] ?? '', 20);
$selectedCourse  = sanitizeText($_POST['selected_course'] ?? '', 150);
$applicationType = sanitizeText($_POST['application_type'] ?? 'Course Application', 80);
$experienceLevel = sanitizeText($_POST['experience_level'] ?? '', 80);
$preferredBatch  = sanitizeText($_POST['preferred_batch'] ?? '', 80);
$goals           = sanitizeText($_POST['goals'] ?? '', 1000);
$browserTz       = sanitizeText($_POST['browser_timezone'] ?? '', 64);
$selectedTz      = sanitizeText($_POST['selected_timezone'] ?? '', 64);
$geoPermission   = sanitizeText($_POST['geolocation_permission'] ?? 'not_requested', 20);
$locationSource  = sanitizeText($_POST['location_source'] ?? 'manual', 10);
$latRaw          = $_POST['latitude'] ?? '';
$lonRaw          = $_POST['longitude'] ?? '';

$errors = [];
if (mb_strlen($fullName) < 2) {
    $errors[] = 'Please enter your full name.';
}
if (!isValidEmail($email)) {
    $errors[] = 'Please enter a valid email address.';
}
if ($countryId <= 0) {
    $errors[] = 'Please select your country.';
}
if (!isValidPhone($phoneNumber)) {
    $errors[] = 'Please enter a valid mobile number.';
}
if ($stateName === '') {
    $errors[] = 'Please enter your state or province.';
}
if ($cityName === '') {
    $errors[] = 'Please enter your city.';
}
if ($pinCode === '') {
    $errors[] = 'Please enter your PIN / ZIP code.';
}
if ($selectedCourse === '') {
    $errors[] = 'Please select a course.';
}
if (!isValidTimezone($selectedTz)) {
    $selectedTz = 'Asia/Kolkata';
}

if (!in_array($geoPermission, ['granted', 'denied', 'unavailable', 'not_requested'], true)) {
    $geoPermission = 'not_requested';
}
if (!in_array($locationSource, ['auto', 'manual'], true)) {
    $locationSource = 'manual';
}

$latitude = null;
$longitude = null;
if ($geoPermission === 'granted' && $latRaw !== '' && $lonRaw !== '') {
    $latVal = filter_var($latRaw, FILTER_VALIDATE_FLOAT);
    $lonVal = filter_var($lonRaw, FILTER_VALIDATE_FLOAT);
    if ($latVal !== false && $lonVal !== false) {
        $latitude = $latVal;
        $longitude = $lonVal;
    }
}

if ($errors) {
    jsonResponse(['success' => false, 'message' => implode(' ', $errors), 'errors' => $errors], 422);
}

try {
    $pdo = getDbConnection();

    $cStmt = $pdo->prepare('SELECT id, name, phone_code FROM countries WHERE id = ? AND is_active = 1 LIMIT 1');
    $cStmt->execute([$countryId]);
    $country = $cStmt->fetch();
    if (!$country) {
        jsonResponse(['success' => false, 'message' => 'Selected country is not supported.'], 422);
    }

    if ($countryCode === '') {
        $countryCode = $country['phone_code'];
    }

    // Duplicate check (same email + course within 24 hours)
    $dupStmt = $pdo->prepare(
        'SELECT id FROM course_applications
         WHERE email = ? AND selected_course = ? AND created_at >= (NOW() - INTERVAL 24 HOUR)
         LIMIT 1'
    );
    $dupStmt->execute([$email, $selectedCourse]);
    if ($dupStmt->fetch()) {
        jsonResponse([
            'success' => false,
            'message' => 'You have already submitted an application for this course recently. Our admissions team will contact you soon!',
        ], 409);
    }

    $insert = $pdo->prepare(
        'INSERT INTO course_applications (
            full_name, email, country_code, phone_number,
            country_id, country_name, state_name, city_name, pin_code,
            selected_course, application_type, experience_level, preferred_batch, goals,
            browser_timezone, selected_timezone, geolocation_permission, latitude, longitude, location_source,
            status, google_sheet_sync_status, ip_address, user_agent
        ) VALUES (
            ?, ?, ?, ?,
            ?, ?, ?, ?, ?,
            ?, ?, ?, ?, ?,
            ?, ?, ?, ?, ?, ?,
            "New", "pending", ?, ?
        )'
    );

    $insert->execute([
        $fullName,
        $email,
        $countryCode,
        $phoneNumber,
        $countryId,
        $country['name'],
        $stateName,
        $cityName,
        $pinCode,
        $selectedCourse,
        $applicationType,
        $experienceLevel !== '' ? $experienceLevel : null,
        $preferredBatch !== '' ? $preferredBatch : null,
        $goals !== '' ? $goals : null,
        $browserTz !== '' ? $browserTz : null,
        $selectedTz,
        $geoPermission,
        $latitude,
        $longitude,
        $locationSource,
        getClientIp(),
        substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
    ]);

    $applicationId = (int) $pdo->lastInsertId();

    GoogleSheetsService::syncCourseApplication($applicationId);

    $_SESSION['thankyou_course'] = [
        'application_id' => $applicationId,
        'name'           => $fullName,
        'course'         => $selectedCourse,
    ];

    jsonResponse([
        'success'        => true,
        'application_id' => $applicationId,
        'redirect_url'   => '/music/thank-you-course.php',
        'message'        => 'Your course application has been submitted! Our admissions advisor will reach out to you shortly.',
    ]);
} catch (Throwable $e) {
    logAppError('course-submit error', ['error' => $e->getMessage()]);
    jsonResponse(['success' => false, 'message' => 'An unexpected error occurred. Please try again.'], 500);
}
