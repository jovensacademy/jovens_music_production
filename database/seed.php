<?php
/**
 * Database schema importer + seeder.
 *
 * Usage (CLI only):  php database/seed.php
 *
 * - Applies database/schema.sql (CREATE TABLE IF NOT EXISTS)
 * - Seeds countries, states, capitals, sample masterclass sessions (India / USA / Canada)
 * - Creates/refreshes the admin user from ADMIN_USERNAME / ADMIN_EMAIL / ADMIN_PASSWORD in .env
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

require_once dirname(__DIR__) . '/config/bootstrap.php';

$dbName = (string) env('DB_NAME', '');
if ($dbName === '') {
    fwrite(STDERR, "DB_NAME is not configured in .env\n");
    exit(1);
}

$host = (string) env('DB_HOST', '127.0.0.1');
$port = (string) env('DB_PORT', '3306');
$user = (string) env('DB_USER', 'root');
$pass = (string) env('DB_PASS', '');

try {
    $server = new PDO(
        "mysql:host={$host};port={$port};charset=utf8mb4",
        $user,
        $pass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $server->exec("CREATE DATABASE IF NOT EXISTS `" . str_replace('`', '', $dbName) . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo = db();
} catch (Throwable $e) {
    fwrite(STDERR, "Database connection failed: " . $e->getMessage() . "\n");
    exit(1);
}

// ---------------------------------------------------------------------------
// 1. Apply schema.sql
// ---------------------------------------------------------------------------
$schemaPath = __DIR__ . '/schema.sql';
$sql = file_get_contents($schemaPath);
if ($sql === false) {
    fwrite(STDERR, "Cannot read {$schemaPath}\n");
    exit(1);
}
// Strip comment lines and split into statements.
$lines = preg_split('/\R/', $sql) ?: [];
$clean = [];
foreach ($lines as $line) {
    if (preg_match('/^\s*--/', $line)) {
        continue;
    }
    $clean[] = $line;
}
$statements = preg_split('/;\s*(?:\R|$)/', implode("\n", $clean)) ?: [];
$applied = 0;
foreach ($statements as $stmt) {
    $stmt = trim($stmt);
    if ($stmt === '') {
        continue;
    }
    $pdo->exec($stmt);
    $applied++;
}
echo "Schema applied ({$applied} statements).\n";

// ---------------------------------------------------------------------------
// 2. Countries
// ---------------------------------------------------------------------------
$countries = [
    ['IN', 'India', '+91'],
    ['US', 'United States', '+1'],
    ['CA', 'Canada', '+1'],
];
$countryStmt = $pdo->prepare(
    'INSERT INTO countries (code, name, phone_code, is_active) VALUES (?, ?, ?, 1)
     ON DUPLICATE KEY UPDATE name = VALUES(name), phone_code = VALUES(phone_code)'
);
$countryIds = [];
foreach ($countries as [$code, $name, $phoneCode]) {
    $countryStmt->execute([$code, $name, $phoneCode]);
    $idStmt = $pdo->prepare('SELECT id FROM countries WHERE code = ?');
    $idStmt->execute([$code]);
    $countryIds[$code] = (int) $idStmt->fetchColumn();
}
echo "Countries seeded: " . count($countryIds) . "\n";

// ---------------------------------------------------------------------------
// 3. States + capital cities
// ---------------------------------------------------------------------------
$geo = [
    'IN' => [
        ['Andhra Pradesh', 'AP', 'Amaravati'], ['Arunachal Pradesh', 'AR', 'Itanagar'], ['Assam', 'AS', 'Dispur'],
        ['Bihar', 'BR', 'Patna'], ['Chhattisgarh', 'CG', 'Raipur'], ['Goa', 'GA', 'Panaji'],
        ['Gujarat', 'GJ', 'Gandhinagar'], ['Haryana', 'HR', 'Chandigarh'], ['Himachal Pradesh', 'HP', 'Shimla'],
        ['Jharkhand', 'JH', 'Ranchi'], ['Karnataka', 'KA', 'Bengaluru'], ['Kerala', 'KL', 'Thiruvananthapuram'],
        ['Madhya Pradesh', 'MP', 'Bhopal'], ['Maharashtra', 'MH', 'Mumbai'], ['Manipur', 'MN', 'Imphal'],
        ['Meghalaya', 'ML', 'Shillong'], ['Mizoram', 'MZ', 'Aizawl'], ['Nagaland', 'NL', 'Kohima'],
        ['Odisha', 'OD', 'Bhubaneswar'], ['Punjab', 'PB', 'Chandigarh'], ['Rajasthan', 'RJ', 'Jaipur'],
        ['Sikkim', 'SK', 'Gangtok'], ['Tamil Nadu', 'TN', 'Chennai'], ['Telangana', 'TS', 'Hyderabad'],
        ['Tripura', 'TR', 'Agartala'], ['Uttar Pradesh', 'UP', 'Lucknow'], ['Uttarakhand', 'UK', 'Dehradun'],
        ['West Bengal', 'WB', 'Kolkata'], ['Andaman and Nicobar Islands', 'AN', 'Port Blair'], ['Chandigarh', 'CH', 'Chandigarh'],
        ['Dadra and Nagar Haveli and Daman and Diu', 'DN', 'Daman'], ['Delhi', 'DL', 'New Delhi'],
        ['Jammu and Kashmir', 'JK', 'Srinagar'], ['Ladakh', 'LA', 'Leh'], ['Lakshadweep', 'LD', 'Kavaratti'],
        ['Puducherry', 'PY', 'Puducherry'],
    ],
    'US' => [
        ['Alabama', 'AL', 'Montgomery'], ['Alaska', 'AK', 'Juneau'], ['Arizona', 'AZ', 'Phoenix'],
        ['Arkansas', 'AR', 'Little Rock'], ['California', 'CA', 'Sacramento'], ['Colorado', 'CO', 'Denver'],
        ['Connecticut', 'CT', 'Hartford'], ['Delaware', 'DE', 'Dover'], ['Florida', 'FL', 'Tallahassee'],
        ['Georgia', 'GA', 'Atlanta'], ['Hawaii', 'HI', 'Honolulu'], ['Idaho', 'ID', 'Boise'],
        ['Illinois', 'IL', 'Springfield'], ['Indiana', 'IN', 'Indianapolis'], ['Iowa', 'IA', 'Des Moines'],
        ['Kansas', 'KS', 'Topeka'], ['Kentucky', 'KY', 'Frankfort'], ['Louisiana', 'LA', 'Baton Rouge'],
        ['Maine', 'ME', 'Augusta'], ['Maryland', 'MD', 'Annapolis'], ['Massachusetts', 'MA', 'Boston'],
        ['Michigan', 'MI', 'Lansing'], ['Minnesota', 'MN', 'Saint Paul'], ['Mississippi', 'MS', 'Jackson'],
        ['Missouri', 'MO', 'Jefferson City'], ['Montana', 'MT', 'Helena'], ['Nebraska', 'NE', 'Lincoln'],
        ['Nevada', 'NV', 'Carson City'], ['New Hampshire', 'NH', 'Concord'], ['New Jersey', 'NJ', 'Trenton'],
        ['New Mexico', 'NM', 'Santa Fe'], ['New York', 'NY', 'Albany'], ['North Carolina', 'NC', 'Raleigh'],
        ['North Dakota', 'ND', 'Bismarck'], ['Ohio', 'OH', 'Columbus'], ['Oklahoma', 'OK', 'Oklahoma City'],
        ['Oregon', 'OR', 'Salem'], ['Pennsylvania', 'PA', 'Harrisburg'], ['Rhode Island', 'RI', 'Providence'],
        ['South Carolina', 'SC', 'Columbia'], ['South Dakota', 'SD', 'Pierre'], ['Tennessee', 'TN', 'Nashville'],
        ['Texas', 'TX', 'Austin'], ['Utah', 'UT', 'Salt Lake City'], ['Vermont', 'VT', 'Montpelier'],
        ['Virginia', 'VA', 'Richmond'], ['Washington', 'WA', 'Olympia'], ['West Virginia', 'WV', 'Charleston'],
        ['Wisconsin', 'WI', 'Madison'], ['Wyoming', 'WY', 'Cheyenne'], ['District of Columbia', 'DC', 'Washington'],
    ],
    'CA' => [
        ['Alberta', 'AB', 'Edmonton'], ['British Columbia', 'BC', 'Victoria'], ['Manitoba', 'MB', 'Winnipeg'],
        ['New Brunswick', 'NB', 'Fredericton'], ['Newfoundland and Labrador', 'NL', "St. John's"],
        ['Nova Scotia', 'NS', 'Halifax'], ['Northwest Territories', 'NT', 'Yellowknife'], ['Nunavut', 'NU', 'Iqaluit'],
        ['Ontario', 'ON', 'Toronto'], ['Prince Edward Island', 'PE', 'Charlottetown'], ['Quebec', 'QC', 'Quebec City'],
        ['Saskatchewan', 'SK', 'Regina'], ['Yukon', 'YT', 'Whitehorse'],
    ],
];

$stateInsert = $pdo->prepare('INSERT IGNORE INTO states (country_id, name, code) VALUES (?, ?, ?)');
$stateFind = $pdo->prepare('SELECT id FROM states WHERE country_id = ? AND name = ?');
$cityInsert = $pdo->prepare('INSERT IGNORE INTO cities (state_id, name) VALUES (?, ?)');
$stateCount = 0;
$cityCount = 0;
foreach ($geo as $code => $rows) {
    $countryId = $countryIds[$code];
    foreach ($rows as [$stateName, $stateCode, $capital]) {
        $stateInsert->execute([$countryId, $stateName, $stateCode]);
        $stateFind->execute([$countryId, $stateName]);
        $stateId = (int) $stateFind->fetchColumn();
        $cityInsert->execute([$stateId, $capital]);
        $stateCount++;
        $cityCount++;
    }
}
echo "States seeded: {$stateCount}, cities seeded: {$cityCount}\n";

// ---------------------------------------------------------------------------
// 4. Sample masterclass sessions (only when there are no active upcoming sessions)
// ---------------------------------------------------------------------------
$existing = (int) $pdo->query('SELECT COUNT(*) FROM masterclass_sessions')->fetchColumn();
$upcoming = (int) $pdo->query('SELECT COUNT(*) FROM masterclass_sessions WHERE is_active = 1 AND session_date >= CURDATE()')->fetchColumn();
if ($upcoming === 0) {
    // [country_code, country, region, title, timezone, day offset from next week, time]
    $plan = [
        ['IN', 'India', 'India (IST)', 'Music Production Masterclass', 'Asia/Kolkata', 0, '19:00:00'],
        ['IN', 'India', 'India (IST)', 'Mixing & Mastering Masterclass', 'Asia/Kolkata', 7, '19:00:00'],
        ['IN', 'India', 'India (IST)', 'Music Production Masterclass', 'Asia/Kolkata', 14, '19:00:00'],
        ['US', 'USA', 'USA — East', 'Music Production Masterclass', 'America/New_York', 0, '11:00:00'],
        ['US', 'USA', 'USA — Central', 'Music Production Masterclass', 'America/Chicago', 1, '11:00:00'],
        ['US', 'USA', 'USA — West', 'Music Production Masterclass', 'America/Los_Angeles', 7, '11:00:00'],
        ['CA', 'Canada', 'Canada — Eastern', 'Music Production Masterclass', 'America/Toronto', 0, '11:00:00'],
        ['CA', 'Canada', 'Canada — Central', 'Music Production Masterclass', 'America/Winnipeg', 1, '11:00:00'],
        ['CA', 'Canada', 'Canada — Pacific', 'Music Production Masterclass', 'America/Vancouver', 7, '11:00:00'],
    ];
    $nowUtc = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $nextSaturday = new DateTimeImmutable('next saturday', new DateTimeZone('UTC'));
    if ($nextSaturday <= $nowUtc) {
        $nextSaturday = $nextSaturday->modify('+7 days');
    }
    $insert = $pdo->prepare(
        'INSERT INTO masterclass_sessions (country_code, country, region, title, session_date, start_time, timezone, is_active, sort_order)
         VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)'
    );
    $order = [];
    foreach ($plan as [$cc, $country, $region, $title, $tz, $dayOffset, $time]) {
        $date = $nextSaturday->modify("+{$dayOffset} days")->format('Y-m-d');
        $order[$cc] = ($order[$cc] ?? 0) + 1;
        $insert->execute([$cc, $country, $region, $title, $date, $time, $tz, $order[$cc]]);
    }
    echo "Masterclass sessions seeded: " . count($plan) . " (previous active upcoming: 0, total rows before: {$existing})\n";
} else {
    echo "Upcoming masterclass sessions already present ({$upcoming}); skipped.\n";
}

// ---------------------------------------------------------------------------
// 5. Admin user from .env
// ---------------------------------------------------------------------------
$adminUser = trim((string) env('ADMIN_USERNAME', ''));
$adminEmail = trim((string) env('ADMIN_EMAIL', ''));
$adminPass = (string) env('ADMIN_PASSWORD', '');
if ($adminUser === '' || $adminEmail === '' || $adminPass === '') {
    fwrite(STDERR, "ADMIN_USERNAME / ADMIN_EMAIL / ADMIN_PASSWORD must be set in .env to seed the admin user.\n");
    exit(1);
}
$hash = password_hash($adminPass, PASSWORD_DEFAULT);
$adminStmt = $pdo->prepare(
    'INSERT INTO admins (username, email, password_hash, is_active) VALUES (?, ?, ?, 1)
     ON DUPLICATE KEY UPDATE email = VALUES(email), password_hash = VALUES(password_hash), is_active = 1'
);
$adminStmt->execute([$adminUser, $adminEmail, $hash]);
echo "Admin user ready: {$adminUser}\n";

// ---------------------------------------------------------------------------
// 6. Summary
// ---------------------------------------------------------------------------
foreach (['admins', 'countries', 'states', 'cities', 'masterclass_sessions', 'masterclass_registrations', 'course_applications', 'admin_activity_logs', 'google_sheet_sync_logs'] as $t) {
    $c = (int) $pdo->query("SELECT COUNT(*) FROM `{$t}`")->fetchColumn();
    echo str_pad($t, 30) . $c . "\n";
}
echo "Done.\n";
