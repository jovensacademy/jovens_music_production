<?php
/**
 * Admin logout (POST + CSRF only).
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !csrf_verify()) {
    redirect(admin_user() ? '/admin/dashboard.php' : '/admin/login.php');
}

$admin = admin_user();
if ($admin) {
    admin_log_activity((int) $admin['id'], 'logout', 'admin', (int) $admin['id']);
}
admin_logout();
redirect('/admin/login.php');
