<?php
/**
 * GET /api/masterclass-list.php?country_id=1 (or country_iso2=IN)
 * Returns active masterclasses and their country-specific schedule.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/bootstrap.php';

try {
    $pdo = getDbConnection();
    $countryId = isset($_GET['country_id']) ? (int) $_GET['country_id'] : 0;
    $iso2 = isset($_GET['country_iso2']) ? strtoupper(trim((string) $_GET['country_iso2'])) : '';

    if ($countryId <= 0 && $iso2 !== '') {
        $cStmt = $pdo->prepare('SELECT id FROM countries WHERE iso2 = ? AND is_active = 1 LIMIT 1');
        $cStmt->execute([$iso2]);
        $cRow = $cStmt->fetch();
        if ($cRow) {
            $countryId = (int) $cRow['id'];
        }
    }

    if ($countryId > 0) {
        $stmt = $pdo->prepare(
            'SELECT m.id, m.title, m.slug, m.instructor_name, m.description,
                    mcs.id AS schedule_id, mcs.webinar_date, mcs.webinar_time, mcs.timezone
             FROM masterclasses m
             JOIN masterclass_country_schedules mcs ON mcs.masterclass_id = m.id
             WHERE m.is_active = 1
               AND m.registration_enabled = 1
               AND mcs.country_id = ?
               AND mcs.is_active = 1
               AND mcs.registration_enabled = 1
             ORDER BY mcs.webinar_date ASC, mcs.webinar_time ASC'
        );
        $stmt->execute([$countryId]);
    } else {
        $stmt = $pdo->query(
            'SELECT id, title, slug, instructor_name, description,
                    NULL AS schedule_id, NULL AS webinar_date, NULL AS webinar_time, NULL AS timezone
             FROM masterclasses
             WHERE is_active = 1 AND registration_enabled = 1
             ORDER BY id ASC'
        );
    }

    $items = $stmt->fetchAll();
    jsonResponse(['success' => true, 'masterclasses' => $items]);
} catch (Throwable $e) {
    logAppError('masterclass-list error', ['error' => $e->getMessage()]);
    jsonResponse(['success' => false, 'message' => 'Unable to load masterclasses.'], 500);
}
