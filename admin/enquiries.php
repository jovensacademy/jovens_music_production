<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/bootstrap.php';
require_once BASE_PATH . '/includes/auth.php';
require_once __DIR__ . '/_layout.php';

requireAdminAuth();
$pdo = getDbConnection();
$statuses = ['New', 'Contacted', 'Interested', 'Converted', 'Not Interested'];

// Status update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    if (verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $id = (int) ($_POST['enquiry_id'] ?? 0);
        $newStatus = (string) ($_POST['status'] ?? '');
        if ($id > 0 && in_array($newStatus, $statuses, true)) {
            $pdo->prepare('UPDATE masterclass_enquiries SET status = ? WHERE id = ?')->execute([$newStatus, $id]);
        }
    }
    header('Location: /admin/enquiries.php?' . http_build_query($_GET));
    exit;
}

$search = trim((string) ($_GET['q'] ?? ''));
$countryId = (int) ($_GET['country_id'] ?? 0);
$masterclassId = (int) ($_GET['masterclass_id'] ?? 0);
$dateFilter = trim((string) ($_GET['date'] ?? ''));

$where = ['1=1'];
$params = [];

if ($search !== '') {
    $where[] = '(me.full_name LIKE ? OR me.email LIKE ? OR me.phone_number LIKE ?)';
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
if ($countryId > 0) {
    $where[] = 'me.country_id = ?';
    $params[] = $countryId;
}
if ($masterclassId > 0) {
    $where[] = 'me.masterclass_id = ?';
    $params[] = $masterclassId;
}
if ($dateFilter !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFilter)) {
    $where[] = 'DATE(me.created_at) = ?';
    $params[] = $dateFilter;
}

$sql = 'SELECT me.*, m.title AS masterclass_title
        FROM masterclass_enquiries me
        JOIN masterclasses m ON m.id = me.masterclass_id
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY me.id DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// CSV Export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="masterclass-enquiries-' . date('Ymd-His') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['ID', 'Full Name', 'Email', 'Country Code', 'Phone', 'Country', 'State', 'City', 'PIN/ZIP', 'Masterclass', 'Browser TZ', 'Selected TZ', 'Geo Permission', 'Location Source', 'Status', 'Sheet Sync', 'Created At']);
    foreach ($rows as $r) {
        fputcsv($out, [
            $r['id'], $r['full_name'], $r['email'], $r['country_code'], $r['phone_number'],
            $r['country_name'], $r['state_name'], $r['city_name'], $r['pin_code'],
            $r['masterclass_title'], $r['browser_timezone'], $r['selected_timezone'],
            $r['geolocation_permission'], $r['location_source'], $r['status'],
            $r['google_sheet_sync_status'], $r['created_at']
        ]);
    }
    fclose($out);
    exit;
}

$countries = $pdo->query('SELECT id, name FROM countries ORDER BY id ASC')->fetchAll();
$masterclasses = $pdo->query('SELECT id, title FROM masterclasses ORDER BY id ASC')->fetchAll();

renderAdminHeader('Masterclass Enquiries', 'enquiries');
?>
<div class="ja-panel p-3 mb-4">
    <form method="GET" class="row g-2 align-items-end">
        <div class="col-md-3">
            <label class="form-label small text-secondary">Search</label>
            <input type="text" name="q" class="form-control form-control-sm" placeholder="Name, email or phone" value="<?= e($search) ?>">
        </div>
        <div class="col-md-2">
            <label class="form-label small text-secondary">Country</label>
            <select name="country_id" class="form-select form-select-sm">
                <option value="0">All Countries</option>
                <?php foreach ($countries as $c): ?>
                    <option value="<?= (int) $c['id'] ?>" <?= $countryId === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label small text-secondary">Masterclass</label>
            <select name="masterclass_id" class="form-select form-select-sm">
                <option value="0">All Masterclasses</option>
                <?php foreach ($masterclasses as $m): ?>
                    <option value="<?= (int) $m['id'] ?>" <?= $masterclassId === (int) $m['id'] ? 'selected' : '' ?>><?= e($m['title']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small text-secondary">Date</label>
            <input type="date" name="date" class="form-control form-control-sm" value="<?= e($dateFilter) ?>">
        </div>
        <div class="col-md-2 d-flex gap-2">
            <button type="submit" class="btn btn-sm btn-warning flex-grow-1">Filter</button>
            <a href="?<?= e(http_build_query(array_merge($_GET, ['export' => 'csv']))) ?>" class="btn btn-sm btn-outline-success">CSV</a>
        </div>
    </form>
</div>

<div class="ja-panel p-3">
    <div class="table-responsive">
        <table class="table table-dark-ja table-sm align-middle mb-0">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Name &amp; Contact</th>
                    <th>Location</th>
                    <th>Masterclass</th>
                    <th>Timezone</th>
                    <th>Status</th>
                    <th>Sync</th>
                    <th>Date</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$rows): ?>
                    <tr><td colspan="8" class="text-center text-secondary py-4">No enquiries found.</td></tr>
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
                            <div class="text-secondary"><?= e($r['country_name'] . ' - ' . $r['pin_code']) ?> (<?= e($r['location_source']) ?>)</div>
                        </td>
                        <td class="small"><?= e($r['masterclass_title']) ?></td>
                        <td class="small text-secondary"><?= e($r['selected_timezone']) ?></td>
                        <td>
                            <form method="POST" class="d-flex gap-1">
                                <?= csrfField() ?>
                                <input type="hidden" name="update_status" value="1">
                                <input type="hidden" name="enquiry_id" value="<?= (int) $r['id'] ?>">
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
