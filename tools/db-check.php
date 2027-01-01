<?php
/**
 * Read-only CLI database & environment health check (never web-accessible, never prints secrets).
 *
 * Usage via SSH:
 *   php tools/db-check.php
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

require_once dirname(__DIR__) . '/config/bootstrap.php';

echo "=== Jovens Academy Production DB & Runtime Check ===\n";
echo 'PHP Version : ' . PHP_VERSION . (PHP_VERSION_ID >= 80200 ? " [OK]\n" : " [ERROR: >= 8.2.0 required]\n");

$requiredExts = ['pdo', 'pdo_mysql', 'curl', 'mbstring', 'json', 'openssl'];
foreach ($requiredExts as $ext) {
    echo sprintf("ext-%-8s: %s\n", $ext, extension_loaded($ext) ? 'OK' : 'MISSING');
}

$envPath = BASE_PATH . '/.env';
echo "\n.env file   : " . (is_file($envPath) ? 'Found' : 'MISSING') . "\n";
echo 'DB_HOST     : ' . (string) env('DB_HOST', '(unset)') . "\n";
echo 'DB_PORT     : ' . (string) env('DB_PORT', '(unset)') . "\n";
echo 'DB_NAME     : ' . (string) env('DB_NAME', '(unset)') . "\n";
echo 'DB_USER     : ' . (string) env('DB_USER', '(unset)') . "\n";
$rawPass = (string) env('DB_PASS', '');
echo 'DB_PASS     : ' . ($rawPass !== '' ? '[SET, length=' . strlen($rawPass) . ']' : '[EMPTY]') . "\n";

try {
    $pdo = db();
    echo "\nPDO Connect : OK (MySQL " . $pdo->query('SELECT VERSION()')->fetchColumn() . ")\n";
    echo 'Current User: ' . $pdo->query('SELECT CURRENT_USER()')->fetchColumn() . "\n";
} catch (Throwable $e) {
    fwrite(STDERR, "\nPDO Connect : FAILED — " . $e->getMessage() . "\n");
    exit(1);
}

$expectedTables = [
    'admins',
    'countries',
    'states',
    'cities',
    'masterclass_sessions',
    'masterclass_registrations',
    'course_applications',
    'admin_activity_logs',
    'google_sheet_sync_logs',
    'login_attempts',
    'rate_limits',
    'location_cache',
];

$existingTables = array_flip($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN));
echo "\n=== Table & Row Check ===\n";
$missing = [];
foreach ($expectedTables as $table) {
    if (!isset($existingTables[$table])) {
        echo sprintf("  %-28s MISSING\n", $table);
        $missing[] = $table;
        continue;
    }
    $count = (int) $pdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn();
    echo sprintf("  %-28s OK (%d rows)\n", $table, $count);
}

$groups = fetch_upcoming_sessions_grouped();
$upcomingTotal = 0;
foreach ($groups as $g) {
    $upcomingTotal += count($g['sessions']);
}
echo "\nUpcoming active masterclass sessions: {$upcomingTotal}\n";
if ($missing) {
    fwrite(STDERR, 'Missing tables: ' . implode(', ', $missing) . "\n");
    exit(1);
}
echo "All checks passed.\n";
