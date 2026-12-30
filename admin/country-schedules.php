<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/bootstrap.php';
require_once BASE_PATH . '/includes/auth.php';
require_once __DIR__ . '/_layout.php';

requireAdminAuth();
$pdo = getDbConnection();
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    $mcId = (int) ($_POST['masterclass_id'] ?? 0);
    $countryId = (int) ($_POST['country_id'] ?? 0);
    $date = sanitizeText($_POST['webinar_date'] ?? '', 20);
    $time = sanitizeText($_POST['webinar_time'] ?? '', 20);
    $tz = sanitizeText($_POST['timezone'] ?? '', 64);
    $isActive = isset($_POST['is_active']) ? 1 : 0;
    $regEnabled = isset($_POST['registration_enabled']) ? 1 : 0;

    if ($mcId > 0 && $countryId > 0 && $date !== '' && $time !== '' && isValidTimezone($tz)) {
        $pdo->prepare(
            'INSERT INTO masterclass_country_schedules (masterclass_id, country_id, webinar_date, webinar_time, timezone, is_active, registration_enabled)
             VALUES (?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
               webinar_date = VALUES(webinar_date),
               webinar_time = VALUES(webinar_time),
               timezone = VALUES(timezone),
               is_active = VALUES(is_active),
               registration_enabled = VALUES(registration_enabled)'
        )->execute([$mcId, $countryId, $date, $time, $tz, $isActive, $regEnabled]);
        $msg = 'Country schedule saved.';
    }
}

$masterclasses = $pdo->query('SELECT id, title FROM masterclasses ORDER BY id ASC')->fetchAll();
$countries = $pdo->query('SELECT id, name, default_timezone FROM countries ORDER BY id ASC')->fetchAll();
$timezones = getSupportedTimezones();

$schedules = $pdo->query(
    'SELECT mcs.*, m.title AS masterclass_title, c.name AS country_name
     FROM masterclass_country_schedules mcs
     JOIN masterclasses m ON m.id = mcs.masterclass_id
     JOIN countries c ON c.id = mcs.country_id
     ORDER BY c.id ASC, mcs.webinar_date ASC'
)->fetchAll();

renderAdminHeader('Country-wise Masterclass Schedules', 'country_schedules');
?>
<?php if ($msg !== ''): ?>
    <div class="alert alert-success py-2 small"><?= e($msg) ?></div>
<?php endif; ?>

<div class="ja-panel p-3 mb-4">
    <h2 class="h6 text-warning mb-3">Set / Update Country Schedule</h2>
    <form method="POST" class="row g-2 align-items-end">
        <?= csrfField() ?>
        <div class="col-md-3">
            <label class="form-label small text-secondary">Masterclass</label>
            <select name="masterclass_id" class="form-select form-select-sm" required>
                <?php foreach ($masterclasses as $m): ?>
                    <option value="<?= (int) $m['id'] ?>"><?= e($m['title']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small text-secondary">Country</label>
            <select name="country_id" class="form-select form-select-sm" required>
                <?php foreach ($countries as $c): ?>
                    <option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small text-secondary">Date</label>
            <input type="date" name="webinar_date" class="form-control form-control-sm" required>
        </div>
        <div class="col-md-2">
            <label class="form-label small text-secondary">Time</label>
            <input type="time" name="webinar_time" class="form-control form-control-sm" required>
        </div>
        <div class="col-md-3">
            <label class="form-label small text-secondary">Timezone</label>
            <select name="timezone" class="form-select form-select-sm" required>
                <?php foreach ($timezones as $k => $v): ?>
                    <option value="<?= e($k) ?>"><?= e($v) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-4 d-flex gap-3 mt-2">
            <div class="form-check">
                <input class="form-check-input" type="checkbox" name="is_active" id="schedActive" checked>
                <label class="form-check-label small" for="schedActive">Active</label>
            </div>
            <div class="form-check">
                <input class="form-check-input" type="checkbox" name="registration_enabled" id="schedReg" checked>
                <label class="form-check-label small" for="schedReg">Registration Open</label>
            </div>
        </div>
        <div class="col-md-2 mt-2">
            <button type="submit" class="btn btn-sm btn-warning w-100">Save Schedule</button>
        </div>
    </form>
</div>

<div class="ja-panel p-3">
    <div class="table-responsive">
        <table class="table table-dark-ja table-sm align-middle mb-0">
            <thead>
                <tr>
                    <th>Country</th>
                    <th>Masterclass</th>
                    <th>Date</th>
                    <th>Time</th>
                    <th>Timezone</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($schedules as $s): ?>
                    <tr>
                        <td class="fw-semibold text-warning"><?= e($s['country_name']) ?></td>
                        <td><?= e($s['masterclass_title']) ?></td>
                        <td><?= e($s['webinar_date']) ?></td>
                        <td><?= e($s['webinar_time']) ?></td>
                        <td class="small text-secondary"><?= e($s['timezone']) ?></td>
                        <td>
                            <span class="badge <?= $s['is_active'] ? 'bg-success' : 'bg-secondary' ?>"><?= $s['is_active'] ? 'Active' : 'Inactive' ?></span>
                            <span class="badge <?= $s['registration_enabled'] ? 'bg-info' : 'bg-secondary' ?>"><?= $s['registration_enabled'] ? 'Open' : 'Closed' ?></span>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php renderAdminFooter(); ?>
