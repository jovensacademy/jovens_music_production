<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/bootstrap.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/services/GoogleSheetsService.php';
require_once __DIR__ . '/_layout.php';

requireAdminAuth();
$pdo = getDbConnection();
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['retry_failed']) && verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    $failed = $pdo->query('SELECT entity_type, entity_id FROM google_sheet_sync_logs WHERE status = "failed" LIMIT 20')->fetchAll();
    $retried = 0;
    foreach ($failed as $f) {
        if ($f['entity_type'] === 'masterclass_enquiry') {
            GoogleSheetsService::syncMasterclassEnquiry((int) $f['entity_id']);
        } else {
            GoogleSheetsService::syncCourseApplication((int) $f['entity_id']);
        }
        $retried++;
    }
    $msg = "Retried {$retried} failed sync record(s).";
}

$syncLogs = $pdo->query('SELECT * FROM google_sheet_sync_logs ORDER BY id DESC LIMIT 30')->fetchAll();
renderAdminHeader('Google Sheets Sync & Settings', 'settings');
?>
<?php if ($msg !== ''): ?>
    <div class="alert alert-info py-2 small"><?= e($msg) ?></div>
<?php endif; ?>

<div class="ja-panel p-3 mb-4">
    <div class="d-flex justify-content-between align-items-center">
        <div>
            <h2 class="h6 text-warning mb-1">Google Sheets Integration</h2>
            <div class="small text-secondary">
                Apps Script URL: <?= env('GOOGLE_APPS_SCRIPT_URL', '') !== '' ? '<span class="text-success">Configured</span>' : '<span class="text-danger">Not Configured in .env</span>' ?>
            </div>
        </div>
        <form method="POST">
            <?= csrfField() ?>
            <button type="submit" name="retry_failed" value="1" class="btn btn-sm btn-warning">
                <i class="fa-solid fa-rotate me-1"></i> Retry Failed Syncs
            </button>
        </form>
    </div>
</div>

<div class="ja-panel p-3">
    <h2 class="h6 text-warning mb-3">Recent Sync Logs</h2>
    <div class="table-responsive">
        <table class="table table-dark-ja table-sm align-middle mb-0">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Entity</th>
                    <th>Sheet</th>
                    <th>Status</th>
                    <th>Retries</th>
                    <th>Error</th>
                    <th>Last Attempt</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$syncLogs): ?>
                    <tr><td colspan="7" class="text-center text-secondary py-3">No sync logs yet.</td></tr>
                <?php else: foreach ($syncLogs as $log): ?>
                    <tr>
                        <td>#<?= (int) $log['id'] ?></td>
                        <td class="small"><?= e($log['entity_type'] . ' #' . $log['entity_id']) ?></td>
                        <td class="small"><?= e($log['sheet_type']) ?></td>
                        <td><span class="badge <?= $log['status'] === 'synced' ? 'bg-success' : ($log['status'] === 'failed' ? 'bg-danger' : 'bg-warning text-dark') ?>"><?= e($log['status']) ?></span></td>
                        <td><?= (int) $log['retry_count'] ?></td>
                        <td class="small text-danger"><?= e($log['error_message'] ?? '') ?></td>
                        <td class="small text-secondary"><?= e($log['last_attempt_at'] ?? '') ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php renderAdminFooter(); ?>
