<?php
/**
 * Admin — Settings & Sync: system health, Google Sheets sync logs with one-click retry.
 * Account credential controls (Change Username / Change Password) are hidden and rejected
 * by default unless ADMIN_ALLOW_CREDENTIAL_EDIT=true is explicitly enabled in .env.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/bootstrap.php';
require_once __DIR__ . '/_layout.php';

$admin = require_admin();
$pdo = db();
$selfPath = '/admin/settings.php';
$adminId = (int) $admin['id'];
$allowCredentialEdit = env_bool('ADMIN_ALLOW_CREDENTIAL_EDIT', false);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $action = input_str($_POST, 'action', 40);
    $anchor = '#sync-logs';
    if ($action === 'update_profile' || $action === 'change_password') {
        if (!$allowCredentialEdit) {
            admin_require_post_csrf($selfPath);
            admin_log_activity($adminId, 'settings.credential_edit_blocked', 'admin', $adminId, ['action' => $action]);
            if (wants_json()) {
                json_error('forbidden', 'Account credential editing is disabled.', 403);
            }
            http_response_code(403);
            admin_layout_start('Settings & Sync', 'settings', ['Settings & Sync' => null]);
            echo '<div class="adm-alert adm-alert--error" role="alert"><i class="fa-solid fa-lock" aria-hidden="true"></i><span>Account credential editing is disabled by server configuration.</span></div>';
            admin_layout_end();
            exit;
        }
        $anchor = $action === 'update_profile' ? '#profile' : '#password';
    }
    if ($action === 'test_smtp') {
        $anchor = '#health';
    }
    admin_require_post_csrf($selfPath . $anchor);

    if ($action === 'test_smtp') {
        $res = MailerService::sendTestEmail();
        admin_log_activity($adminId, 'smtp.test', null, null, ['ok' => $res['ok'], 'recipients' => $res['recipients']]);
        if ($res['ok']) {
            admin_flash('success', 'SMTP test email delivered to ' . implode(', ', $res['recipients']) . '.');
        } else {
            admin_flash('error', 'SMTP test email failed: ' . ($res['error'] ?? 'unknown error'));
        }
        admin_redirect($selfPath . '#health');
    }

    if ($allowCredentialEdit && $action === 'update_profile') {
        $username = trim(input_str($_POST, 'username', 100));
        $email = trim(input_str($_POST, 'email', 190));
        $errors = [];
        if (!preg_match('/^[A-Za-z0-9._-]{3,60}$/', $username)) {
            $errors[] = 'Username must be 3–60 characters (letters, numbers, dot, underscore or dash).';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
            $errors[] = 'Enter a valid email address.';
        }
        if ($errors) {
            admin_flash('error', implode(' ', $errors));
            admin_redirect($selfPath . $anchor);
        }
        $dup = $pdo->prepare('SELECT id FROM admins WHERE (username = ? OR email = ?) AND id <> ? LIMIT 1');
        $dup->execute([$username, $email, $adminId]);
        if ($dup->fetch()) {
            admin_flash('error', 'That username or email is already used by another admin account.');
            admin_redirect($selfPath . $anchor);
        }
        $pdo->prepare('UPDATE admins SET username = ?, email = ? WHERE id = ?')->execute([$username, $email, $adminId]);
        admin_log_activity($adminId, 'profile.update', 'admin', $adminId, ['username' => $username, 'email' => $email]);
        admin_flash('success', 'Profile updated.');
        admin_redirect($selfPath . $anchor);
    }

    if ($allowCredentialEdit && $action === 'change_password') {
        $current = (string) ($_POST['current_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');
        $stmt = $pdo->prepare('SELECT password_hash FROM admins WHERE id = ? LIMIT 1');
        $stmt->execute([$adminId]);
        $hash = (string) ($stmt->fetchColumn() ?: '');
        $errors = [];
        if ($hash === '' || !password_verify($current, $hash)) {
            $errors[] = 'Current password is incorrect.';
        }
        if (strlen($new) < 8) {
            $errors[] = 'New password must be at least 8 characters.';
        }
        if (!hash_equals($new, $confirm)) {
            $errors[] = 'New password and confirmation do not match.';
        }
        if ($errors) {
            admin_flash('error', implode(' ', $errors));
            admin_redirect($selfPath . $anchor);
        }
        $pdo->prepare('UPDATE admins SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($new, PASSWORD_DEFAULT), $adminId]);
        admin_log_activity($adminId, 'password.change', 'admin', $adminId);
        admin_flash('success', 'Password changed.');
        admin_redirect($selfPath . $anchor);
    }

    if ($action === 'retry') {
        $type = input_str($_POST, 'enquiry_type', 20);
        $id = input_int($_POST, 'enquiry_id');
        if ($id === null || !in_array($type, ['masterclass', 'course'], true)) {
            admin_flash('error', 'Invalid sync target.');
            admin_redirect($selfPath . $anchor);
        }
        $result = GoogleSheetsService::retry($type, $id);
        admin_log_activity($adminId, 'sheets.retry', $type, $id, ['ok' => $result['ok']]);
        if ($result['ok']) {
            admin_flash('success', 'Synced to Google Sheets successfully.');
        } else {
            admin_flash('error', 'Google Sheets sync failed: ' . ($result['error'] ?? 'unknown error'));
        }
        admin_redirect($selfPath . $anchor);
    }

    if ($action === 'retry_failed') {
        $targets = [];
        foreach ([
            ['type' => 'masterclass', 'table' => 'masterclass_registrations'],
            ['type' => 'course', 'table' => 'course_applications'],
        ] as $src) {
            $rows = $pdo->query("SELECT id FROM {$src['table']} WHERE google_sheet_sync_status IN ('failed', 'pending') ORDER BY id ASC LIMIT 20")->fetchAll();
            foreach ($rows as $row) {
                $targets[] = ['type' => $src['type'], 'id' => (int) $row['id']];
            }
        }
        $targets = array_slice($targets, 0, 20);
        if (!$targets) {
            admin_flash('success', 'No unsynced or failed records to retry.');
            admin_redirect($selfPath . $anchor);
        }
        $ok = 0;
        $failed = 0;
        $lastError = '';
        foreach ($targets as $t) {
            $res = GoogleSheetsService::retry($t['type'], $t['id']);
            if ($res['ok']) {
                $ok++;
            } else {
                $failed++;
                $lastError = (string) ($res['error'] ?? '');
            }
        }
        admin_log_activity($adminId, 'sheets.retry_failed', null, null, ['ok' => $ok, 'failed' => $failed]);
        if ($failed === 0) {
            admin_flash('success', "Retried {$ok} record(s); all synced successfully.");
        } else {
            admin_flash('error', "Retried " . count($targets) . " record(s): {$ok} succeeded, {$failed} failed." . ($lastError !== '' ? ' Last error: ' . $lastError : ''));
        }
        admin_redirect($selfPath . $anchor);
    }

    admin_flash('error', 'Unknown action.');
    admin_redirect($selfPath);
}

// ---- Sync logs (paginated, filterable) -------------------------------------
$logFilter = input_str($_GET, 'status', 10);
if (!in_array($logFilter, ['success', 'failed'], true)) {
    $logFilter = '';
}
$logPage = max(1, input_int($_GET, 'page') ?? 1);
$perPage = 25;
$where = $logFilter !== '' ? ' WHERE l.status = ?' : '';
$params = $logFilter !== '' ? [$logFilter] : [];

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM google_sheet_sync_logs l{$where}");
$countStmt->execute($params);
$logTotal = (int) $countStmt->fetchColumn();
$logPages = max(1, (int) ceil($logTotal / $perPage));
$logPage = min($logPage, $logPages);
$offset = ($logPage - 1) * $perPage;

$logsStmt = $pdo->prepare(
    "SELECT l.*, COALESCE(m.full_name, c.full_name) AS full_name, COALESCE(m.email, c.email) AS email,
            COALESCE(m.google_sheet_sync_status, c.google_sheet_sync_status) AS current_sync_status
     FROM google_sheet_sync_logs l
     LEFT JOIN masterclass_registrations m ON l.enquiry_type = 'masterclass' AND m.id = l.enquiry_id
     LEFT JOIN course_applications c ON l.enquiry_type = 'course' AND c.id = l.enquiry_id
     {$where}
     ORDER BY l.id DESC
     LIMIT {$perPage} OFFSET {$offset}"
);
$logsStmt->execute($params);
$logs = $logsStmt->fetchAll();

$failedCurrent = (int) $pdo->query(
    "SELECT (SELECT COUNT(*) FROM masterclass_registrations WHERE google_sheet_sync_status IN ('failed', 'pending'))
          + (SELECT COUNT(*) FROM course_applications WHERE google_sheet_sync_status IN ('failed', 'pending'))"
)->fetchColumn();

// ---- System health ---------------------------------------------------------
$health = ['db' => ['ok' => false, 'message' => ''], 'sheets' => ['ok' => false, 'message' => ''], 'logs' => ['ok' => false, 'message' => ''], 'env' => ['ok' => true, 'message' => '']];
try {
    $version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
    $tableCount = (int) $pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchColumn();
    $pending = (int) $pdo->query(
        "SELECT (SELECT COUNT(*) FROM masterclass_registrations WHERE google_sheet_sync_status = 'pending')
              + (SELECT COUNT(*) FROM course_applications WHERE google_sheet_sync_status = 'pending')"
    )->fetchColumn();
    $health['db'] = ['ok' => true, 'message' => 'Connected to ' . (string) env('DB_NAME', '') . " (MySQL {$version}, {$tableCount} tables, {$pending} awaiting first sync)."];
} catch (Throwable $e) {
    log_app_error('settings db health check failed', ['error' => $e->getMessage()]);
    $health['db'] = ['ok' => false, 'message' => 'Database check failed.'];
}
$sheets = GoogleSheetsService::health();
$sheetsPrefix = !$sheets['configured']
    ? 'Not configured. '
    : (($sheets['mode'] ?? '') === 'webhook' ? 'Apps Script webhook configured. ' : 'Service account configured. ');
$health['sheets'] = [
    'ok' => (bool) $sheets['connected'],
    'message' => $sheetsPrefix . (string) $sheets['message'],
];
$smtpHealth = MailerService::health(false);
$health['smtp'] = [
    'ok'      => $smtpHealth['configured'],
    'message' => $smtpHealth['summary'],
];
$logsDir = BASE_PATH . '/logs';
$health['logs'] = [
    'ok' => is_dir($logsDir) && is_writable($logsDir),
    'message' => is_dir($logsDir) && is_writable($logsDir) ? 'logs/app.log is writable.' : 'logs/ directory is missing or not writable.',
];
$health['env'] = [
    'ok' => true,
    'message' => 'APP_ENV=' . (string) env('APP_ENV', 'production') . ' · PHP ' . PHP_VERSION . ' · timezone ' . date_default_timezone_get(),
];

admin_layout_start('Settings & Sync', 'settings', ['Settings & Sync' => null]);
?>

<?php if ($allowCredentialEdit): ?>
<div class="adm-grid-2 adm-grid-2--even">
    <section class="adm-card" id="profile">
        <div class="adm-card__head">
            <div>
                <h2 class="adm-card__title">Admin profile</h2>
                <p class="adm-card__hint">The username or email you use to sign in to this panel.</p>
            </div>
        </div>
        <form method="post" action="<?= e($selfPath) ?>#profile" class="adm-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_profile">
            <div class="adm-form-grid">
                <div class="adm-field">
                    <label for="username">Username</label>
                    <input class="adm-input" id="username" type="text" name="username" value="<?= e((string) $admin['username']) ?>" maxlength="60" autocomplete="username" required>
                </div>
                <div class="adm-field">
                    <label for="email">Email</label>
                    <input class="adm-input" id="email" type="email" name="email" value="<?= e((string) $admin['email']) ?>" maxlength="190" autocomplete="email" required>
                </div>
            </div>
            <div class="adm-form-actions">
                <button type="submit" class="adm-btn adm-btn--primary adm-btn--sm"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Save profile</button>
            </div>
        </form>
    </section>

    <section class="adm-card" id="password">
        <div class="adm-card__head">
            <div>
                <h2 class="adm-card__title">Change password</h2>
                <p class="adm-card__hint">Minimum 8 characters. You stay signed in after changing it.</p>
            </div>
        </div>
        <form method="post" action="<?= e($selfPath) ?>#password" class="adm-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="change_password">
            <div class="adm-field" style="margin-bottom:15px">
                <label for="current_password">Current password</label>
                <input class="adm-input" id="current_password" type="password" name="current_password" autocomplete="current-password" required>
            </div>
            <div class="adm-form-grid">
                <div class="adm-field">
                    <label for="new_password">New password</label>
                    <input class="adm-input" id="new_password" type="password" name="new_password" minlength="8" autocomplete="new-password" required>
                </div>
                <div class="adm-field">
                    <label for="confirm_password">Confirm new password</label>
                    <input class="adm-input" id="confirm_password" type="password" name="confirm_password" minlength="8" autocomplete="new-password" required>
                </div>
            </div>
            <div class="adm-form-actions">
                <button type="submit" class="adm-btn adm-btn--primary adm-btn--sm"><i class="fa-solid fa-key" aria-hidden="true"></i> Update password</button>
            </div>
        </form>
    </section>
</div>
<?php endif; ?>

<section class="adm-card" id="health">
    <div class="adm-card__head">
        <div>
            <h2 class="adm-card__title">System health</h2>
            <p class="adm-card__hint">Database, Google Sheets webhook connectivity, and writable log directory.</p>
        </div>
        <a class="adm-btn adm-btn--ghost adm-btn--sm" href="<?= e($selfPath) ?>#health"><i class="fa-solid fa-rotate" aria-hidden="true"></i> Refresh</a>
    </div>
    <ul class="adm-health-list">
        <li>
            <div>
                <strong>Database</strong>
                <div class="adm-health-list__msg"><?= e($health['db']['message']) ?></div>
            </div>
            <span class="adm-badge <?= $health['db']['ok'] ? 'adm-badge--green' : 'adm-badge--red' ?>"><?= $health['db']['ok'] ? 'Healthy' : 'Problem' ?></span>
        </li>
        <li>
            <div>
                <strong>Google Sheets</strong>
                <div class="adm-health-list__msg"><?= e($health['sheets']['message']) ?></div>
            </div>
            <span class="adm-badge <?= $health['sheets']['ok'] ? 'adm-badge--green' : 'adm-badge--red' ?>"><?= $health['sheets']['ok'] ? 'Connected' : 'Not connected' ?></span>
        </li>
        <li>
            <div>
                <strong>SMTP Email</strong>
                <div class="adm-health-list__msg"><?= e($health['smtp']['message']) ?></div>
            </div>
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                <span class="adm-badge <?= $health['smtp']['ok'] ? 'adm-badge--green' : 'adm-badge--red' ?>"><?= $health['smtp']['ok'] ? 'Configured' : 'Not configured' ?></span>
                <?php if ($health['smtp']['ok']): ?>
                <form method="post" action="<?= e($selfPath) ?>#health" class="adm-inline-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="test_smtp">
                    <button type="submit" class="adm-btn adm-btn--primary adm-btn--sm">
                        <i class="fa-regular fa-paper-plane" aria-hidden="true"></i> Send test email
                    </button>
                </form>
                <?php endif; ?>
            </div>
        </li>
        <li>
            <div>
                <strong>Logs</strong>
                <div class="adm-health-list__msg"><?= e($health['logs']['message']) ?></div>
            </div>
            <span class="adm-badge <?= $health['logs']['ok'] ? 'adm-badge--green' : 'adm-badge--red' ?>"><?= $health['logs']['ok'] ? 'Writable' : 'Problem' ?></span>
        </li>
        <li>
            <div>
                <strong>Environment</strong>
                <div class="adm-health-list__msg"><?= e($health['env']['message']) ?></div>
            </div>
            <span class="adm-badge adm-badge--blue">Info</span>
        </li>
    </ul>
</section>

<section class="adm-card" id="sync-logs">
    <div class="adm-card__head">
        <div>
            <h2 class="adm-card__title">Google Sheets sync logs</h2>
            <p class="adm-card__hint">Every sync attempt is logged. Unsynced or failed rows are never lost and can be retried here.</p>
        </div>
        <form method="post" action="<?= e($selfPath) ?>#sync-logs" class="adm-inline-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="retry_failed">
            <button type="submit" class="adm-btn adm-btn--primary adm-btn--sm"<?= $failedCurrent === 0 ? ' disabled' : '' ?>>
                <i class="fa-solid fa-rotate" aria-hidden="true"></i> Retry unsynced / failed (<?= e((string) $failedCurrent) ?>)
            </button>
        </form>
    </div>

    <div class="adm-tabs" role="tablist" aria-label="Filter sync logs">
        <a class="adm-tab<?= $logFilter === '' ? ' is-active' : '' ?>" href="<?= e($selfPath) ?>?status=#sync-logs">All logs</a>
        <a class="adm-tab<?= $logFilter === 'failed' ? ' is-active' : '' ?>" href="<?= e($selfPath) ?>?status=failed#sync-logs">Failed</a>
        <a class="adm-tab<?= $logFilter === 'success' ? ' is-active' : '' ?>" href="<?= e($selfPath) ?>?status=success#sync-logs">Synced</a>
    </div>

    <?php if ($logs): ?>
    <div class="adm-table-wrap">
        <table class="adm-table">
            <thead>
                <tr>
                    <th>Attempted</th>
                    <th>Type</th>
                    <th>Record</th>
                    <th>Status</th>
                    <th>Error</th>
                    <th class="is-right">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($logs as $log): ?>
                <tr>
                    <td><span class="adm-date-cell"><?= e(admin_fmt_dt((string) $log['attempted_at'])) ?></span></td>
                    <td>
                        <span class="adm-badge <?= $log['enquiry_type'] === 'masterclass' ? 'adm-badge--gold' : 'adm-badge--blue' ?>"><?= e($log['enquiry_type'] === 'masterclass' ? 'Masterclass' : 'Course') ?></span>
                    </td>
                    <td>
                        <span class="adm-cell-main"><?= e((string) ($log['full_name'] ?? '—')) ?></span>
                        <span class="adm-cell-sub">#<?= e((string) $log['enquiry_id']) ?><?= !empty($log['email']) ? ' · ' . e((string) $log['email']) : '' ?></span>
                    </td>
                    <td><?= admin_sync_badge((string) $log['status']) ?></td>
                    <td><span class="adm-cell-sub"><?= $log['error_message'] ? e(mb_substr((string) $log['error_message'], 0, 160)) : '—' ?></span></td>
                    <td class="is-right">
                        <?php if ($log['status'] === 'failed' && ($log['current_sync_status'] ?? '') !== 'success'): ?>
                        <form method="post" action="<?= e($selfPath) ?>#sync-logs" class="adm-inline-form">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="retry">
                            <input type="hidden" name="enquiry_type" value="<?= e((string) $log['enquiry_type']) ?>">
                            <input type="hidden" name="enquiry_id" value="<?= e((string) $log['enquiry_id']) ?>">
                            <button type="submit" class="adm-btn adm-btn--primary adm-btn--sm"><i class="fa-solid fa-rotate" aria-hidden="true"></i> Retry</button>
                        </form>
                        <?php else: ?>
                        <span class="adm-cell-sub">—</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($logPages > 1): ?>
    <nav class="adm-pagination" aria-label="Sync log pagination">
        <span>Showing <?= e((string) ($offset + 1)) ?>–<?= e((string) min($logTotal, $offset + $perPage)) ?> of <?= e((string) $logTotal) ?></span>
        <div class="adm-pagination__links">
            <?php for ($p = max(1, $logPage - 2); $p <= min($logPages, $logPage + 2); $p++): ?>
            <a class="adm-page-link<?= $p === $logPage ? ' is-active' : '' ?>" href="<?= e($selfPath . '?' . admin_query($logFilter !== '' ? ['status' => $logFilter] : [], ['page' => $p])) ?>#sync-logs"<?= $p === $logPage ? ' aria-current="page"' : '' ?>><?= e((string) $p) ?></a>
            <?php endfor; ?>
        </div>
    </nav>
    <?php endif; ?>
    <?php else: ?>
    <p class="adm-empty">No sync log entries yet.</p>
    <?php endif; ?>
</section>

<?php admin_layout_end(); ?>
