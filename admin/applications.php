<?php
/**
 * Admin — Course applications: compact leads registry, primary-blue filter bar,
 * status updates, CSV export, Google Sheets retry, Eye details modal, and CSRF-safe delete.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/bootstrap.php';
require_once __DIR__ . '/_layout.php';

$admin = require_admin();
$pdo = db();
$selfPath = '/admin/applications.php';
$returnTo = admin_current_return($selfPath);

// ---------------------------------------------------------------------------
// POST actions: status update, retry Google Sheets sync, delete application
// ---------------------------------------------------------------------------
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    admin_require_post_csrf($returnTo);
    $action = input_str($_POST, 'action', 40);
    $id = input_int($_POST, 'id');
    $back = admin_safe_return($selfPath);

    if ($action === 'update_status' && $id) {
        $status = input_str($_POST, 'status', 20);
        if (!in_array($status, ['new', 'contacted', 'enrolled', 'rejected'], true)) {
            admin_flash('error', 'Invalid status.');
        } else {
            $stmt = $pdo->prepare('SELECT id FROM course_applications WHERE id = ?');
            $stmt->execute([$id]);
            if (!$stmt->fetchColumn()) {
                admin_flash('error', 'Application not found.');
            } else {
                $pdo->prepare('UPDATE course_applications SET status = ? WHERE id = ?')->execute([$status, $id]);
                admin_log_activity((int) $admin['id'], 'application.status', 'course_application', $id, ['status' => $status]);
                admin_flash('success', 'Application #' . $id . ' status updated to "' . ucfirst($status) . '".');
            }
        }
    } elseif ($action === 'retry_sync' && $id) {
        $result = GoogleSheetsService::retry('course', $id);
        admin_log_activity((int) $admin['id'], 'sheets.retry', 'course_application', $id, ['ok' => $result['ok']]);
        if ($result['ok']) {
            admin_flash('success', 'Application #' . $id . ' synced to Google Sheets.');
        } else {
            admin_flash('error', 'Google Sheets sync failed: ' . ($result['error'] ?? 'unknown error'));
        }
    } elseif ($action === 'delete' && $id) {
        $stmt = $pdo->prepare('SELECT id, full_name, email FROM course_applications WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $target = $stmt->fetch();
        if (!$target) {
            admin_flash('error', 'Application #' . $id . ' not found.');
        } else {
            $pdo->beginTransaction();
            try {
                $pdo->prepare("DELETE FROM google_sheet_sync_logs WHERE enquiry_type = 'course' AND enquiry_id = ?")->execute([$id]);
                $pdo->prepare('DELETE FROM course_applications WHERE id = ?')->execute([$id]);
                $pdo->commit();
                admin_log_activity((int) $admin['id'], 'application.delete', 'course_application', $id, [
                    'full_name' => (string) $target['full_name'],
                    'email'     => (string) $target['email'],
                ]);
                admin_flash('success', 'Application #' . $id . ' (' . (string) $target['full_name'] . ') deleted.');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                log_app_error('admin delete course application failed', ['id' => $id, 'error' => $e->getMessage()]);
                admin_flash('error', 'Could not delete application #' . $id . '.');
            }
        }
    } else {
        admin_flash('error', 'Unknown action.');
    }
    admin_redirect($back);
}

// ---------------------------------------------------------------------------
// Filters
// ---------------------------------------------------------------------------
$q = input_str($_GET, 'q', 120);
$fCountry = canonical_country(input_str($_GET, 'country', 20)) ?? '';
$dateFrom = input_str($_GET, 'date_from', 10);
$dateTo = input_str($_GET, 'date_to', 10);
$fCourse = input_str($_GET, 'course', 40);
$fSync = input_str($_GET, 'sync', 20);
$fSource = input_str($_GET, 'source', 20);
$fStatus = input_str($_GET, 'status', 20);
$perPage = input_int($_GET, 'per_page') ?? 20;
if (!in_array($perPage, [10, 20, 50], true)) {
    $perPage = 20;
}

$isDate = static fn(string $d): bool => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && checkdate((int) substr($d, 5, 2), (int) substr($d, 8, 2), (int) substr($d, 0, 4));
if (!$isDate($dateFrom)) { $dateFrom = ''; }
if (!$isDate($dateTo)) { $dateTo = ''; }
if (!in_array($fCourse, COURSE_OPTIONS, true)) { $fCourse = ''; }
if (!in_array($fSync, ['pending', 'success', 'failed'], true)) { $fSync = ''; }
if (!in_array($fSource, ['gps', 'pincode', 'ip', 'manual'], true)) { $fSource = ''; }
if (!in_array($fStatus, ['new', 'contacted', 'enrolled', 'rejected'], true)) { $fStatus = ''; }

$where = [];
$params = [];
if ($q !== '') {
    $idMatch = preg_match('/^#?(\d{1,10})$/', $q, $m) ? (int) $m[1] : null;
    $like = '%' . addcslashes($q, '\\%_') . '%';
    if ($idMatch !== null) {
        $where[] = '(id = ? OR full_name LIKE ? OR email LIKE ? OR phone LIKE ?)';
        array_push($params, $idMatch, $like, $like, $like);
    } else {
        $where[] = '(full_name LIKE ? OR email LIKE ? OR phone LIKE ?)';
        array_push($params, $like, $like, $like);
    }
}
if ($fCountry !== '') {
    $where[] = 'country = ?';
    $params[] = $fCountry;
}
if ($dateFrom !== '') {
    $where[] = 'created_at >= ?';
    $params[] = $dateFrom . ' 00:00:00';
}
if ($dateTo !== '') {
    $where[] = 'created_at < ?';
    $params[] = gmdate('Y-m-d', strtotime($dateTo . ' +1 day')) . ' 00:00:00';
}
if ($fCourse !== '') {
    $where[] = 'course_opted = ?';
    $params[] = $fCourse;
}
if ($fSync !== '') {
    $where[] = 'google_sheet_sync_status = ?';
    $params[] = $fSync;
}
if ($fSource !== '') {
    $where[] = 'location_source = ?';
    $params[] = $fSource;
}
if ($fStatus !== '') {
    $where[] = 'status = ?';
    $params[] = $fStatus;
}
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

// ---------------------------------------------------------------------------
// CSV export (filtered rows, all pages)
// ---------------------------------------------------------------------------
if (($_GET['export'] ?? '') === 'csv') {
    $stmt = $pdo->prepare('SELECT * FROM course_applications' . $whereSql . ' ORDER BY created_at DESC, id DESC');
    $stmt->execute($params);
    $rows = [];
    foreach ($stmt->fetchAll() as $r) {
        $rows[] = [
            $r['id'], $r['created_at'], $r['full_name'], $r['email'], $r['phone'], $r['dob'], $r['country'],
            $r['specialization'], $r['course_opted'], $r['message'] ?? '', $r['timezone'], $r['local_time'],
            $r['latitude'], $r['longitude'], $r['location_source'], $r['ip_address'], $r['status'],
            $r['google_sheet_sync_status'], $r['google_sheet_error'],
        ];
    }
    admin_log_activity((int) $admin['id'], 'application.export', 'course_application', null, ['rows' => count($rows)]);
    admin_export_csv('course-applications-' . gmdate('Ymd-His') . '.csv', [
        'ID', 'Created (UTC)', 'Full Name', 'Email', 'Phone', 'Date of Birth', 'Country', 'Specialization',
        'Course Opted For', 'Message', 'User Timezone', 'Local Time', 'Latitude', 'Longitude',
        'Location Source', 'IP Address', 'Status', 'Google Sheet Sync Status', 'Sync Error',
    ], $rows);
}

// ---------------------------------------------------------------------------
// Listing with pagination
// ---------------------------------------------------------------------------
$filters = [
    'q' => $q, 'country' => $fCountry, 'date_from' => $dateFrom, 'date_to' => $dateTo,
    'course' => $fCourse, 'sync' => $fSync, 'source' => $fSource, 'status' => $fStatus,
    'per_page' => $perPage !== 20 ? $perPage : '',
];

$stmt = $pdo->prepare('SELECT COUNT(*) FROM course_applications' . $whereSql);
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();

$pg = paginate($total, max(1, input_int($_GET, 'page') ?? 1), $perPage);
$stmt = $pdo->prepare(
    'SELECT * FROM course_applications' . $whereSql
    . ' ORDER BY created_at DESC, id DESC LIMIT ' . (int) $pg['per_page'] . ' OFFSET ' . (int) $pg['offset']
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$exportQuery = admin_query($filters, ['export' => 'csv']);

admin_layout_start('Course Applications', 'applications', ['Course Applications' => null]);
?>

<section class="adm-card adm-leads-card">
    <div class="adm-leads-head">
        <div>
            <h2 class="adm-leads-head__title">All Course Applications</h2>
            <p class="adm-leads-head__sub">Compact application registry, admission status pipeline, and Google Sheets sync tracking · <?= e((string) $total) ?> total application<?= $total === 1 ? '' : 's' ?></p>
        </div>
        <div class="adm-leads-head__tools">
            <form method="get" action="<?= e($selfPath) ?>" class="adm-inline-form">
                <?php foreach ($filters as $fk => $fv): if ($fk === 'per_page' || $fv === '' || $fv === null) continue; ?>
                    <input type="hidden" name="<?= e($fk) ?>" value="<?= e((string) $fv) ?>">
                <?php endforeach; ?>
                <label class="adm-rows-pill" for="admPerPage">
                    <span>Rows:</span>
                    <select id="admPerPage" name="per_page" data-auto-submit>
                        <?php foreach ([10, 20, 50] as $pp): ?>
                            <option value="<?= $pp ?>"<?= $perPage === $pp ? ' selected' : '' ?>><?= $pp ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </form>
            <a class="adm-btn adm-btn--export adm-btn--sm" href="<?= e($selfPath . '?' . $exportQuery) ?>">
                <i class="fa-solid fa-file-csv" aria-hidden="true"></i> Export CSV
            </a>
        </div>
    </div>

    <form method="get" action="<?= e($selfPath) ?>" class="adm-leads-filters" aria-label="Filter course applications">
        <?php if ($perPage !== 20): ?>
            <input type="hidden" name="per_page" value="<?= e((string) $perPage) ?>">
        <?php endif; ?>

        <div class="adm-leads-filters__row">
            <div class="adm-search-box">
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <label class="adm-visually-hidden" for="f-q">Search applications</label>
                <input class="adm-input" type="search" id="f-q" name="q" value="<?= e($q) ?>" placeholder="Student name, email, mobile, ID...">
            </div>

            <div>
                <label class="adm-visually-hidden" for="f-course">Course</label>
                <select class="adm-select" id="f-course" name="course">
                    <option value="">All Courses</option>
                    <?php foreach (COURSE_OPTIONS as $c): ?>
                    <option value="<?= e($c) ?>"<?= $fCourse === $c ? ' selected' : '' ?>><?= e($c) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label class="adm-visually-hidden" for="f-status">Status</label>
                <select class="adm-select" id="f-status" name="status">
                    <option value="">All Statuses</option>
                    <?php foreach (['new' => 'New', 'contacted' => 'Contacted', 'enrolled' => 'Enrolled', 'rejected' => 'Rejected'] as $v => $l): ?>
                    <option value="<?= e($v) ?>"<?= $fStatus === $v ? ' selected' : '' ?>><?= e($l) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label class="adm-visually-hidden" for="f-country">Country</label>
                <select class="adm-select" id="f-country" name="country">
                    <option value="">All Countries</option>
                    <?php foreach (['India', 'USA', 'Canada'] as $c): ?>
                    <option value="<?= e($c) ?>"<?= $fCountry === $c ? ' selected' : '' ?>><?= e(country_label($c)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label class="adm-visually-hidden" for="f-sync">Sheet Sync</label>
                <select class="adm-select" id="f-sync" name="sync">
                    <option value="">All Sync Statuses</option>
                    <?php foreach (['success' => 'Synced', 'failed' => 'Failed', 'pending' => 'Pending'] as $v => $l): ?>
                    <option value="<?= e($v) ?>"<?= $fSync === $v ? ' selected' : '' ?>><?= e($l) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="adm-leads-filters__bar">
            <div class="adm-leads-filters__dates">
                <label class="adm-date-field" for="f-from">
                    <span>From:</span>
                    <input type="date" id="f-from" name="date_from" value="<?= e($dateFrom) ?>">
                </label>
                <label class="adm-date-field" for="f-to">
                    <span>To:</span>
                    <input type="date" id="f-to" name="date_to" value="<?= e($dateTo) ?>">
                </label>
                <div>
                    <label class="adm-visually-hidden" for="f-source">Location Source</label>
                    <select class="adm-select" id="f-source" name="source" style="width:auto;min-width:148px">
                        <option value="">All Sources</option>
                        <?php foreach (['gps' => 'GPS', 'pincode' => 'Pincode', 'ip' => 'IP', 'manual' => 'Manual'] as $v => $l): ?>
                        <option value="<?= e($v) ?>"<?= $fSource === $v ? ' selected' : '' ?>><?= e($l) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="adm-leads-filters__btns">
                <a class="adm-btn adm-btn--ghost adm-btn--sm" href="<?= e($selfPath . ($perPage !== 20 ? '?per_page=' . $perPage : '')) ?>">Reset</a>
                <button type="submit" class="adm-btn adm-btn--primary adm-btn--sm">
                    <i class="fa-solid fa-filter" aria-hidden="true"></i> Filter
                </button>
            </div>
        </div>
    </form>

    <?php if (!$rows): ?>
        <p class="adm-empty">No course applications match these filters.</p>
    <?php else: ?>
    <div class="adm-table-wrap">
        <table class="adm-table adm-table--leads">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Student Name</th>
                    <th>Email</th>
                    <th>Mobile</th>
                    <th>Course</th>
                    <th>Location</th>
                    <th>Sheet Sync</th>
                    <th>Status</th>
                    <th>Registration Date</th>
                    <th class="is-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $r):
                    $rid = (int) $r['id'];
                    $fullPhone = trim((string) ($r['phone'] ?? ''));
                    $telHref = preg_replace('/[^+\d]/', '', $fullPhone) ?: $fullPhone;
                    $countryDisp = country_label((string) $r['country']);
                    $courseTitle = trim((string) ($r['course_opted'] ?? '')) ?: 'Course';
                    $specText = trim((string) ($r['specialization'] ?? ''));
                    $coords = ($r['latitude'] !== null && $r['longitude'] !== null)
                        ? ((string) $r['latitude'] . ', ' . (string) $r['longitude'])
                        : '—';
                    $statusNorm = in_array((string) $r['status'], ['new', 'contacted', 'enrolled', 'rejected'], true)
                        ? (string) $r['status']
                        : 'new';

                    $modalPayload = [
                        'type'                  => 'course',
                        'id'                    => $rid,
                        'full_name'             => (string) $r['full_name'],
                        'email'                 => (string) $r['email'],
                        'phone'                 => $fullPhone,
                        'dob'                   => (string) ($r['dob'] ?? ''),
                        'specialization'        => $specText,
                        'message'               => (string) ($r['message'] ?? ''),
                        'country'               => $countryDisp,
                        'state'                 => '—',
                        'city'                  => '—',
                        'pincode'               => '—',
                        'timezone'              => (string) ($r['timezone'] ?? ''),
                        'location_source_label' => admin_source_label((string) ($r['location_source'] ?? '')),
                        'coordinates'           => $coords,
                        'ip_address'            => (string) ($r['ip_address'] ?? ''),
                        'created_at_display'    => admin_fmt_dt((string) $r['created_at']) . ' UTC',
                        'program_title'         => $courseTitle,
                        'program_schedule'      => $specText !== '' ? $specText : '—',
                        'status'                => $statusNorm,
                        'sync_status'           => (string) $r['google_sheet_sync_status'],
                        'sync_error'            => (string) ($r['google_sheet_error'] ?? ''),
                    ];
                    $modalJson = json_encode($modalPayload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
                ?>
                <tr>
                    <td><span class="adm-id-pill">#<?= e((string) $rid) ?></span></td>
                    <td>
                        <span class="adm-lead-name" title="<?= e((string) $r['full_name']) ?>"><?= e((string) $r['full_name']) ?></span>
                    </td>
                    <td>
                        <span class="adm-trunc-cell" title="<?= e((string) $r['email']) ?>">
                            <i class="fa-regular fa-envelope" aria-hidden="true"></i>
                            <span class="adm-trunc-cell__text"><?= e((string) $r['email']) ?></span>
                        </span>
                    </td>
                    <td>
                        <a class="adm-phone-link" href="tel:<?= e($telHref) ?>" title="Call <?= e($fullPhone) ?>">
                            <i class="fa-solid fa-phone" aria-hidden="true"></i>
                            <span><?= e($fullPhone) ?></span>
                        </a>
                    </td>
                    <td>
                        <div class="adm-program-cell" title="<?= e($courseTitle . ($specText !== '' ? ' · ' . $specText : '')) ?>">
                            <span class="adm-program-pill"><?= e($courseTitle) ?></span>
                            <?php if ($specText !== ''): ?>
                                <span class="adm-program-sub"><?= e($specText) ?></span>
                            <?php endif; ?>
                        </div>
                    </td>
                    <td>
                        <span class="adm-loc-text" title="<?= e($countryDisp) ?>"><?= e($countryDisp) ?></span>
                    </td>
                    <td>
                        <div class="adm-sync-cell">
                            <?= admin_sync_badge((string) $r['google_sheet_sync_status'], $r['google_sheet_error'] !== null ? (string) $r['google_sheet_error'] : null) ?>
                            <?php if ($r['google_sheet_sync_status'] !== 'success'): ?>
                            <form method="post" action="<?= e($selfPath) ?>" class="adm-inline-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="retry_sync">
                                <input type="hidden" name="id" value="<?= e((string) $rid) ?>">
                                <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
                                <button type="submit" class="adm-icon-btn adm-icon-btn--mini" title="Retry Google Sheet sync" aria-label="Retry Google Sheet sync for #<?= e((string) $rid) ?>">
                                    <i class="fa-solid fa-rotate" aria-hidden="true"></i>
                                </button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </td>
                    <td>
                        <form method="post" action="<?= e($selfPath) ?>" class="adm-status-form">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="update_status">
                            <input type="hidden" name="id" value="<?= e((string) $rid) ?>">
                            <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
                            <label class="adm-visually-hidden" for="st-<?= e((string) $rid) ?>">Status for #<?= e((string) $rid) ?></label>
                            <select class="adm-select adm-status-select adm-status-select--<?= e($statusNorm) ?>" id="st-<?= e((string) $rid) ?>" name="status" data-auto-submit>
                                <?php foreach (['new' => 'New', 'contacted' => 'Contacted', 'enrolled' => 'Enrolled', 'rejected' => 'Rejected'] as $v => $l): ?>
                                <option value="<?= e($v) ?>"<?= $statusNorm === $v ? ' selected' : '' ?>><?= e($l) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <noscript><button type="submit" class="adm-btn adm-btn--sm">Save</button></noscript>
                        </form>
                    </td>
                    <td><span class="adm-date-cell"><?= e(admin_fmt_dt((string) $r['created_at'])) ?></span></td>
                    <td class="is-right">
                        <div class="adm-row-actions">
                            <button type="button" class="adm-icon-btn adm-icon-btn--view" data-view-lead="<?= e((string) $modalJson) ?>" title="View Details" aria-label="View details for <?= e((string) $r['full_name']) ?>">
                                <i class="fa-regular fa-eye" aria-hidden="true"></i>
                            </button>
                            <button type="button" class="adm-icon-btn adm-icon-btn--delete" data-delete-lead="1" data-delete-id="<?= e((string) $rid) ?>" data-delete-name="<?= e((string) $r['full_name']) ?>" title="Delete" aria-label="Delete application #<?= e((string) $rid) ?>">
                                <i class="fa-regular fa-trash-can" aria-hidden="true"></i>
                            </button>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="adm-leads-foot">
        <span>Showing <strong><?= e((string) ($pg['offset'] + 1)) ?>–<?= e((string) min($pg['total'], $pg['offset'] + $pg['per_page'])) ?></strong> of <strong><?= e((string) $pg['total']) ?></strong> total applications (Page <?= e((string) $pg['page']) ?> of <?= e((string) $pg['pages']) ?>)</span>
        <div class="adm-pagination__links">
            <a class="adm-page-link<?= $pg['page'] <= 1 ? ' is-disabled' : '' ?>" href="<?= e($selfPath . '?' . admin_query($filters, ['page' => max(1, $pg['page'] - 1)])) ?>">&larr; Previous</a>
            <?php
            $startP = max(1, $pg['page'] - 2);
            $endP = min($pg['pages'], $pg['page'] + 2);
            for ($p = $startP; $p <= $endP; $p++): ?>
            <a class="adm-page-link<?= $p === $pg['page'] ? ' is-active' : '' ?>" href="<?= e($selfPath . '?' . admin_query($filters, ['page' => $p])) ?>"<?= $p === $pg['page'] ? ' aria-current="page"' : '' ?>><?= e((string) $p) ?></a>
            <?php endfor; ?>
            <a class="adm-page-link<?= $pg['page'] >= $pg['pages'] ? ' is-disabled' : '' ?>" href="<?= e($selfPath . '?' . admin_query($filters, ['page' => min($pg['pages'], $pg['page'] + 1)])) ?>">Next &rarr;</a>
        </div>
    </div>
    <?php endif; ?>
</section>

<?php
admin_render_lead_modals($selfPath, $returnTo, 'application');
admin_layout_end();
