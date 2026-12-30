<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/bootstrap.php';
require_once BASE_PATH . '/includes/auth.php';
require_once __DIR__ . '/_layout.php';

requireAdminAuth();
$pdo = getDbConnection();

$totalEnquiries = (int) $pdo->query('SELECT COUNT(*) FROM masterclass_enquiries')->fetchColumn();
$totalApps = (int) $pdo->query('SELECT COUNT(*) FROM course_applications')->fetchColumn();
$todayEnquiries = (int) $pdo->query('SELECT COUNT(*) FROM masterclass_enquiries WHERE DATE(created_at) = CURDATE()')->fetchColumn();
$upcomingSchedules = (int) $pdo->query('SELECT COUNT(*) FROM masterclass_country_schedules WHERE is_active = 1 AND webinar_date >= CURDATE()')->fetchColumn();

$byCountry = $pdo->query(
    'SELECT c.name, COUNT(me.id) AS total
     FROM countries c
     LEFT JOIN masterclass_enquiries me ON me.country_id = c.id
     GROUP BY c.id, c.name'
)->fetchAll(PDO::FETCH_KEY_PAIR);

$recentEnquiries = $pdo->query(
    'SELECT me.id, me.full_name, me.email, me.country_name, m.title AS masterclass_title, me.status, me.google_sheet_sync_status, me.created_at
     FROM masterclass_enquiries me
     JOIN masterclasses m ON m.id = me.masterclass_id
     ORDER BY me.id DESC LIMIT 8'
)->fetchAll();

renderAdminHeader('Dashboard Overview', 'dashboard');
?>
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="ja-panel p-3">
            <div class="small text-secondary">Total Masterclass Enquiries</div>
            <div class="fs-2 fw-bold text-warning"><?= $totalEnquiries ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="ja-panel p-3">
            <div class="small text-secondary">Total Course Applications</div>
            <div class="fs-2 fw-bold text-info"><?= $totalApps ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="ja-panel p-3">
            <div class="small text-secondary">Today's Enquiries</div>
            <div class="fs-2 fw-bold text-success"><?= $todayEnquiries ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="ja-panel p-3">
            <div class="small text-secondary">Upcoming Schedules</div>
            <div class="fs-2 fw-bold text-white"><?= $upcomingSchedules ?></div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="ja-panel p-3 d-flex justify-content-between align-items-center">
            <span>India Enquiries</span>
            <span class="badge bg-warning text-dark fs-6"><?= (int) ($byCountry['India'] ?? 0) ?></span>
        </div>
    </div>
    <div class="col-md-4">
        <div class="ja-panel p-3 d-flex justify-content-between align-items-center">
            <span>USA Enquiries</span>
            <span class="badge bg-warning text-dark fs-6"><?= (int) ($byCountry['United States'] ?? 0) ?></span>
        </div>
    </div>
    <div class="col-md-4">
        <div class="ja-panel p-3 d-flex justify-content-between align-items-center">
            <span>Canada Enquiries</span>
            <span class="badge bg-warning text-dark fs-6"><?= (int) ($byCountry['Canada'] ?? 0) ?></span>
        </div>
    </div>
</div>

<div class="ja-panel p-3">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h6 mb-0 text-warning">Recent Masterclass Enquiries</h2>
        <a href="/admin/enquiries.php" class="btn btn-sm btn-outline-light">View All</a>
    </div>
    <div class="table-responsive">
        <table class="table table-dark-ja table-sm align-middle mb-0">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Country</th>
                    <th>Masterclass</th>
                    <th>Status</th>
                    <th>Sheet Sync</th>
                    <th>Registered</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$recentEnquiries): ?>
                    <tr><td colspan="8" class="text-center text-secondary py-3">No enquiries yet.</td></tr>
                <?php else: foreach ($recentEnquiries as $row): ?>
                    <tr>
                        <td>#<?= (int) $row['id'] ?></td>
                        <td><?= e($row['full_name']) ?></td>
                        <td><?= e($row['email']) ?></td>
                        <td><?= e($row['country_name']) ?></td>
                        <td><?= e($row['masterclass_title']) ?></td>
                        <td><span class="badge bg-secondary"><?= e($row['status']) ?></span></td>
                        <td><span class="badge <?= $row['google_sheet_sync_status'] === 'synced' ? 'bg-success' : ($row['google_sheet_sync_status'] === 'failed' ? 'bg-danger' : 'bg-warning text-dark') ?>"><?= e($row['google_sheet_sync_status']) ?></span></td>
                        <td class="small text-secondary"><?= e($row['created_at']) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php renderAdminFooter(); ?>
