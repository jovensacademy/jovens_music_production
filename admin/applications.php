<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/bootstrap.php';
require_once BASE_PATH . '/includes/auth.php';
require_once __DIR__ . '/_layout.php';

requireAdminAuth();
$pdo = getDbConnection();
$statuses = ['New', 'Contacted', 'Interested', 'Converted', 'Not Interested'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    if (verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $id = (int) ($_POST['application_id'] ?? 0);
        $newStatus = (string) ($_POST['status'] ?? '');
        if ($id > 0 && in_array($newStatus, $statuses, true)) {
            $pdo->prepare('UPDATE course_applications SET status = ? WHERE id = ?')->execute([$newStatus, $id]);
        }
    }
    header('Location: /admin/applications.php?' . http_build_query($_GET));
    exit;
}

$search = trim((string) ($_GET['q'] ?? ''));
$where = ['1=1'];
$params = [];
if ($search !== '') {
    $where[] = '(full_name LIKE ? OR email LIKE ? OR phone_number LIKE ? OR selected_course LIKE ?)';
    $like = '%' . $search . '%';
    $params = [$like, $like, $like, $like];
}

$stmt = $pdo->prepare('SELECT * FROM course_applications WHERE ' . implode(' AND ', $where) . ' ORDER BY id DESC');
$stmt->execute($params);
$rows = $stmt->fetchAll();

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="course-applications-' . date('Ymd-His') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['ID', 'Full Name', 'Email', 'Phone', 'Country', 'State', 'City', 'PIN/ZIP', 'Course', 'Level', 'Batch', 'Status', 'Sheet Sync', 'Created At']);
    foreach ($rows as $r) {
        fputcsv($out, [
            $r['id'], $r['full_name'], $r['email'], $r['country_code'] . ' ' . $r['phone_number'],
            $r['country_name'], $r['state_name'], $r['city_name'], $r['pin_code'],
            $r['selected_course'], $r['experience_level'], $r['preferred_batch'],
            $r['status'], $r['google_sheet_sync_status'], $r['created_at']
        ]);
    }
    fclose($out);
    exit;
}

renderAdminHeader('Course Applications', 'applications');
?>
<div class="ja-panel p-3 mb-4">
    <form method="GET" class="row g-2 align-items-end">
        <div class="col-md-6">
            <input type="text" name="q" class="form-control form-control-sm" placeholder="Search name, email, phone or course" value="<?= e($search) ?>">
        </div>
        <div class="col-md-3 d-flex gap-2">
            <button type="submit" class="btn btn-sm btn-warning">Search</button>
            <a href="?<?= e(http_build_query(array_merge($_GET, ['export' => 'csv']))) ?>" class="btn btn-sm btn-outline-success">Export CSV</a>
        </div>
    </form>
</div>

<div class="ja-panel p-3">
    <div class="table-responsive">
        <table class="table table-dark-ja table-sm align-middle mb-0">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Applicant</th>
                    <th>Location</th>
                    <th>Course &amp; Batch</th>
                    <th>Status</th>
                    <th>Sync</th>
                    <th>Applied</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$rows): ?>
                    <tr><td colspan="7" class="text-center text-secondary py-4">No applications found.</td></tr>
                <?php else: foreach ($rows as $r): ?>
                    <tr>
                        <td>#<?= (int) $r['id'] ?></td>
                        <td>
                            <div class="fw-semibold"><?= e($r['full_name']) ?></div>
                            <div class="small text-secondary"><?= e($r['email']) ?></div>
                            <div class="small text-secondary"><?= e($r['country_code'] . ' ' . $r['phone_number']) ?></div>
                        </td>
                        <td class="small">
                            <div><?= e($r['city_name'] . ', ' . $r['state_name']) ?></div>
                            <div class="text-secondary"><?= e($r['country_name'] . ' - ' . $r['pin_code']) ?></div>
                        </td>
                        <td class="small">
                            <div class="fw-semibold text-warning"><?= e($r['selected_course']) ?></div>
                            <div class="text-secondary"><?= e(($r['experience_level'] ?: '-') . ' | ' . ($r['preferred_batch'] ?: '-')) ?></div>
                        </td>
                        <td>
                            <form method="POST">
                                <?= csrfField() ?>
                                <input type="hidden" name="update_status" value="1">
                                <input type="hidden" name="application_id" value="<?= (int) $r['id'] ?>">
                                <select name="status" class="form-select form-select-sm" style="width: 130px;" onchange="this.form.submit()">
                                    <?php foreach ($statuses as $st): ?>
                                        <option value="<?= e($st) ?>" <?= $r['status'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </form>
                        </td>
                        <td><span class="badge <?= $r['google_sheet_sync_status'] === 'synced' ? 'bg-success' : ($r['google_sheet_sync_status'] === 'failed' ? 'bg-danger' : 'bg-warning text-dark') ?>"><?= e($r['google_sheet_sync_status']) ?></span></td>
                        <td class="small text-secondary"><?= e($r['created_at']) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php renderAdminFooter(); ?>
