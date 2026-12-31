<?php
/**
 * Server-side validation for public forms. Every field is validated here;
 * client-side validation is only a convenience.
 */
declare(strict_types=1);

const COURSE_OPTIONS = ['Music Production', 'Mixing & Mastering'];
const SPECIALIZATIONS = [
    'Music Production', 'Mixing & Mastering', 'Sound Design', 'Audio Engineering',
    'Music Composition', 'DJ / Electronic Music', 'Voice / Singing', 'Other',
];

/** Look up an active country row by canonical key (India | USA | Canada). */
function country_row(string $canonical): ?array
{
    $code = country_code_for($canonical);
    if ($code === '') {
        return null;
    }
    $stmt = db()->prepare('SELECT id, code, name, phone_code FROM countries WHERE code = ? AND is_active = 1');
    $stmt->execute([$code]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/** Find a state name for a country (case-insensitive); returns the canonical DB name or null. */
function match_state_name(int $countryId, string $input): ?string
{
    $stmt = db()->prepare('SELECT name FROM states WHERE country_id = ?');
    $stmt->execute([$countryId]);
    $needle = mb_strtolower(trim($input));
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $name) {
        if (mb_strtolower($name) === $needle) {
            return $name;
        }
    }
    return null;
}

/** Clean a person's / place name: trim, collapse whitespace. */
function clean_text(string $v): string
{
    return trim(preg_replace('/\s+/u', ' ', $v) ?? $v);
}

/** Validate a full name. */
function valid_full_name(string $v): bool
{
    return (bool) preg_match("/^[\\p{L}\\p{M}][\\p{L}\\p{M}\\s.'’\\-]{1,118}$/u", $v);
}

/** Validate a city name. */
function valid_city(string $v): bool
{
    return (bool) preg_match("/^[\\p{L}\\p{M}][\\p{L}\\p{M}\\s.'’()\\-]{1,98}$/u", $v);
}

/** Validate a specialization text. */
function valid_specialization(string $v): bool
{
    return (bool) preg_match("/^[\\p{L}\\p{M}0-9][\\p{L}\\p{M}0-9\\s&\\/+\\-.,()#'’]{1,98}$/u", $v);
}

/** Validate and normalise an email address. */
function valid_email(string $v): bool
{
    return $v !== '' && strlen($v) <= 190 && filter_var($v, FILTER_VALIDATE_EMAIL) !== false;
}

/** Normalise a phone number (strip common separators). */
function normalise_phone(string $v): string
{
    $v = preg_replace('/[\s\-().]/', '', $v) ?? $v;
    if (str_starts_with($v, '00')) {
        $v = '+' . substr($v, 2);
    }
    return $v;
}

/**
 * Strip a leading dial code that matches $dialCode (e.g. "+91 98765 43210", "919876543210",
 * "09876543210" for India) so the single "Include your country code" phone field validates
 * against the national-number rules. Returns digits only.
 */
function strip_dial_code(string $phone, string $dialCode): string
{
    $digits = preg_replace('/\D+/', '', $phone) ?? '';
    $cc = ltrim($dialCode, '+');
    if ($cc !== '' && strlen($digits) === 10 + strlen($cc) && str_starts_with($digits, $cc)) {
        return substr($digits, strlen($cc));
    }
    if ($cc === '91' && strlen($digits) === 11 && str_starts_with($digits, '0')) {
        return substr($digits, 1);
    }
    return $digits;
}

/** Validate a pincode / postal code for a canonical country; returns the normalised value or null. */
function normalise_pincode(string $country, string $v): ?string
{
    $v = trim($v);
    if ($country === 'India') {
        $digits = preg_replace('/\s+/', '', $v) ?? $v;
        return preg_match('/^[1-9][0-9]{5}$/', $digits) ? $digits : null;
    }
    if ($country === 'USA') {
        return preg_match('/^\d{5}(-\d{4})?$/', $v) ? $v : null;
    }
    if ($country === 'Canada') {
        $compact = strtoupper(preg_replace('/[\s\-]+/', '', $v) ?? $v);
        if (!preg_match('/^[A-Z]\d[A-Z]\d[A-Z]\d$/', $compact)) {
            return null;
        }
        return substr($compact, 0, 3) . ' ' . substr($compact, 3);
    }
    return null;
}

/**
 * Validate shared geolocation fields.
 *
 * @return array{timezone:string,latitude:?float,longitude:?float,location_source:string,local_time:string}
 */
function validate_location_fields(array $in, string $defaultTimezone, array &$errors): array
{
    $timezone = input_str($in, 'timezone', 64);
    if ($timezone === '') {
        $timezone = $defaultTimezone;
    }
    if (!is_valid_timezone($timezone)) {
        $errors['timezone'] = 'Invalid timezone.';
        $timezone = $defaultTimezone;
    }

    $lat = input_float($in, 'latitude');
    $lng = input_float($in, 'longitude');
    if (($lat === null) !== ($lng === null)) {
        $errors['location'] = 'Latitude and longitude must be provided together.';
        $lat = null;
        $lng = null;
    }
    if ($lat !== null && ($lat < -90 || $lat > 90)) {
        $errors['location'] = 'Invalid latitude.';
        $lat = null;
    }
    if ($lng !== null && ($lng < -180 || $lng > 180)) {
        $errors['location'] = 'Invalid longitude.';
        $lng = null;
    }
    if (isset($errors['location'])) {
        $lat = null;
        $lng = null;
    }

    $source = input_str($in, 'location_source', 10);
    if (!in_array($source, ['gps', 'pincode', 'ip', 'manual'], true)) {
        $source = 'manual';
    }
    if ($source === 'gps' && ($lat === null || $lng === null)) {
        $source = 'manual';
    }
    if ($source === 'manual' && $lat !== null && $lng !== null) {
        $source = 'gps';
    }

    $localTime = (new DateTimeImmutable('now', new DateTimeZone($timezone)))->format('c');

    return [
        'timezone'        => $timezone,
        'latitude'        => $lat,
        'longitude'       => $lng,
        'location_source' => $source,
        'local_time'      => $localTime,
    ];
}

/**
 * Validate a masterclass registration payload.
 *
 * @return array{errors:array<string,string>,data:array<string,mixed>}
 */
function validate_masterclass_registration(array $in): array
{
    $errors = [];
    $data = [];

    $fullName = clean_text(input_str($in, 'full_name', 120));
    if ($fullName === '' || !valid_full_name($fullName)) {
        $errors['full_name'] = 'Please enter your full name (letters, spaces, apostrophes and hyphens only).';
    }

    $email = mb_strtolower(input_str($in, 'email', 190));
    if (!valid_email($email)) {
        $errors['email'] = 'Please enter a valid email address.';
    }

    $phoneCc = input_str($in, 'phone_country_code', 8);
    if (!in_array($phoneCc, ['+91', '+1'], true)) {
        $errors['phone_country_code'] = 'Please choose a valid country code (+91 or +1).';
    }

    $phone = strip_dial_code(normalise_phone(input_str($in, 'phone', 25)), $phoneCc);
    if ($phoneCc === '+91') {
        if (!preg_match('/^[6-9][0-9]{9}$/', $phone)) {
            $errors['phone'] = 'Enter a valid 10-digit Indian mobile number (starting with 6–9).';
        }
    } elseif ($phoneCc === '+1') {
        if (!preg_match('/^[0-9]{10}$/', $phone)) {
            $errors['phone'] = 'Enter a valid 10-digit US/Canada phone number.';
        }
    } else {
        $errors['phone'] = 'Please enter a valid phone number.';
    }

    $country = canonical_country(input_str($in, 'country', 50));
    if ($country === null) {
        $errors['country'] = 'Please choose your country.';
    }

    $stateInput = clean_text(input_str($in, 'state', 100));
    $state = null;
    if ($stateInput === '') {
        $errors['state'] = 'Please enter your state.';
    } elseif ($country !== null) {
        $cRow = country_row($country);
        if ($cRow && ($matched = match_state_name((int) $cRow['id'], $stateInput)) !== null) {
            $state = $matched;
        } else {
            $errors['state'] = 'Please choose a valid state for the selected country.';
        }
    }

    $city = clean_text(input_str($in, 'city', 100));
    if ($city === '' || !valid_city($city)) {
        $errors['city'] = 'Please enter a valid city name.';
    }

    $pincode = '';
    $pincodeRaw = input_str($in, 'pincode', 12);
    if ($pincodeRaw === '') {
        $errors['pincode'] = 'Please enter your pincode / ZIP code.';
    } elseif ($country !== null) {
        $pin = normalise_pincode($country, $pincodeRaw);
        if ($pin === null) {
            $errors['pincode'] = match ($country) {
                'India'  => 'Enter a valid 6-digit Indian pincode.',
                'USA'    => 'Enter a valid 5-digit US ZIP code.',
                'Canada' => 'Enter a valid Canadian postal code (e.g. K1A 0B1).',
                default  => 'Enter a valid pincode.',
            };
        } else {
            $pincode = $pin;
        }
    }

    $specialization = clean_text(input_str($in, 'specialization', 100));
    if ($specialization === '' || !valid_specialization($specialization)) {
        $errors['specialization'] = 'Please enter your specialization.';
    }

    $sessionId = input_int($in, 'masterclass_session_id');
    $session = null;
    if ($sessionId === null || $sessionId <= 0) {
        $errors['masterclass_session_id'] = 'Please choose a masterclass session.';
    } else {
        $stmt = db()->prepare('SELECT * FROM masterclass_sessions WHERE id = ? AND is_active = 1');
        $stmt->execute([$sessionId]);
        $row = $stmt->fetch();
        if (!$row) {
            $errors['masterclass_session_id'] = 'The selected masterclass is no longer available. Please choose another.';
        } elseif (($startsAt = to_utc_iso((string) $row['session_date'], (string) $row['start_time'], (string) $row['timezone'])) === null
            || strtotime($startsAt) === false || strtotime($startsAt) <= time()) {
            $errors['masterclass_session_id'] = 'The selected masterclass has already started. Please choose an upcoming session.';
        } elseif ($country !== null && $row['country'] !== $country) {
            $errors['masterclass_session_id'] = 'Please choose a masterclass in your selected country.';
        } else {
            $session = $row;
        }
    }

    $defaultTz = $session['timezone'] ?? 'UTC';
    $location = validate_location_fields($in, $defaultTz, $errors);

    if (!$errors) {
        $data = [
            'full_name'               => $fullName,
            'email'                   => $email,
            'phone_country_code'      => $phoneCc,
            'phone'                   => $phone,
            'country'                 => $country,
            'state'                   => $state,
            'city'                    => $city,
            'pincode'                 => $pincode,
            'specialization'          => $specialization,
            'masterclass_session_id'  => (int) $session['id'],
            'timezone'                => $location['timezone'],
            'local_time'              => $location['local_time'],
            'latitude'                => $location['latitude'],
            'longitude'               => $location['longitude'],
            'location_source'         => $location['location_source'],
        ];
        $data['_session'] = $session;
    }

    return ['errors' => $errors, 'data' => $data];
}

/**
 * Validate a course application payload.
 *
 * @return array{errors:array<string,string>,data:array<string,mixed>}
 */
function validate_course_application(array $in): array
{
    $errors = [];
    $data = [];

    $fullName = clean_text(input_str($in, 'full_name', 120));
    if ($fullName === '' || !valid_full_name($fullName)) {
        $errors['full_name'] = 'Please enter your full name (letters, spaces, apostrophes and hyphens only).';
    }

    $email = mb_strtolower(input_str($in, 'email', 190));
    if (!valid_email($email)) {
        $errors['email'] = 'Please enter a valid email address.';
    }

    $phone = normalise_phone(input_str($in, 'phone', 25));
    if (!preg_match('/^\+?[0-9]{7,15}$/', $phone)) {
        $errors['phone'] = 'Enter a valid phone number with country code (7–15 digits).';
    }

    $dobRaw = input_str($in, 'dob', 10);
    if ($dobRaw === '') {
        $errors['dob'] = 'Please enter your date of birth.';
    } else {
        $dob = DateTimeImmutable::createFromFormat('!Y-m-d', $dobRaw);
        $validFormat = $dob && $dob->format('Y-m-d') === $dobRaw;
        if (!$validFormat) {
            $errors['dob'] = 'Please enter a valid date of birth (YYYY-MM-DD).';
        } else {
            $today = new DateTimeImmutable('today');
            $age = (int) $dob->diff($today)->y;
            if ($dob > $today || $age < 5 || $age > 100) {
                $errors['dob'] = 'Please enter a valid date of birth.';
            }
        }
    }

    $country = canonical_country(input_str($in, 'country', 50));
    if ($country === null) {
        $errors['country'] = 'Please choose your country.';
    }

    $specialization = clean_text(input_str($in, 'specialization', 100));
    if ($specialization === '' || !valid_specialization($specialization)) {
        $errors['specialization'] = 'Please enter your specialization.';
    }

    $course = input_str($in, 'course_opted', 60);
    if (!in_array($course, COURSE_OPTIONS, true)) {
        $errors['course_opted'] = 'Please choose a course: Music Production or Mixing & Mastering.';
    }

    $message = trim(input_str($in, 'message', 1000));

    $location = validate_location_fields($in, 'Asia/Kolkata', $errors);

    if (!$errors) {
        $data = [
            'full_name'         => $fullName,
            'email'             => $email,
            'phone'             => $phone,
            'dob'               => $dobRaw,
            'country'           => $country,
            'specialization'    => $specialization,
            'course_opted'      => $course,
            'message'           => $message,
            'verification_code' => '',
            'timezone'          => $location['timezone'],
            'local_time'        => $location['local_time'],
            'latitude'          => $location['latitude'],
            'longitude'         => $location['longitude'],
            'location_source'   => $location['location_source'],
        ];
    }

    return ['errors' => $errors, 'data' => $data];
}
