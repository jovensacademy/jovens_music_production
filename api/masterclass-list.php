<?php
/**
 * GET /api/masterclass-list.php
 * Active upcoming masterclass sessions grouped by country (India, USA, Canada).
 * Always reads live from masterclass_sessions — admin changes appear immediately.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    json_error('method_not_allowed', 'Use GET for this endpoint.', 405, [], ['Allow' => 'GET']);
}

try {
    $groups = fetch_upcoming_sessions_grouped();
} catch (Throwable $e) {
    log_app_error('masterclass-list failed', ['error' => $e->getMessage()]);
    json_error('server_error', 'Could not load masterclasses right now.', 500);
}

$byCountry = [];
foreach ($groups as $group) {
    $byCountry[(string) $group['country_code']] = [
        'key'          => (string) $group['key'],
        'country'      => (string) $group['country'],
        'country_code' => (string) $group['country_code'],
        'sessions'     => $group['sessions'],
    ];
}

json_response([
    'success'      => true,
    'generated_at' => gmdate('c'),
    'groups'       => $groups,
    'by_country'   => $byCountry,
]);
