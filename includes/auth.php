<?php
/**
 * Admin authentication & session management.
 * Supports .env ADMIN_USERNAME / ADMIN_PASSWORD_HASH and admins table.
 */
declare(strict_types=1);

function isAdminLoggedIn(): bool
{
    return !empty($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true;
}

function requireAdminAuth(): void
{
    if (!isAdminLoggedIn()) {
        header('Location: /admin/login.php');
        exit;
    }
}

function getCurrentAdmin(): array
{
    return [
        'id'       => $_SESSION['admin_id'] ?? null,
        'username' => $_SESSION['admin_username'] ?? 'Admin',
        'role'     => $_SESSION['admin_role'] ?? 'admin',
    ];
}

function attemptAdminLogin(string $username, string $password): array
{
    $now = time();
    $attempts = $_SESSION['admin_login_attempts'] ?? [];
    $attempts = array_values(array_filter($attempts, static fn(int $ts): bool => ($now - $ts) < 900));

    if (count($attempts) >= 5) {
        return ['success' => false, 'message' => 'Too many failed login attempts. Please try again in 15 minutes.'];
    }

    $envUser = env('ADMIN_USERNAME', '');
    $envHash = env('ADMIN_PASSWORD_HASH', '');

    $authenticated = false;
    $adminId = null;
    $role = 'super_admin';

    // 1. Check .env credentials
    if ($envUser !== '' && $envHash !== '' && hash_equals($envUser, $username) && password_verify($password, $envHash)) {
        $authenticated = true;
    } else {
        // 2. Fallback to admins table
        try {
            $pdo = getDbConnection();
            $stmt = $pdo->prepare('SELECT id, username, password_hash, role, is_active FROM admins WHERE username = ? LIMIT 1');
            $stmt->execute([$username]);
            $row = $stmt->fetch();
            if ($row && (int) $row['is_active'] === 1 && password_verify($password, $row['password_hash'])) {
                $authenticated = true;
                $adminId = (int) $row['id'];
                $role = $row['role'];
                $pdo->prepare('UPDATE admins SET last_login_at = NOW(), failed_attempts = 0 WHERE id = ?')->execute([$adminId]);
            }
        } catch (Throwable $e) {
            logAppError('Admin login DB error', ['error' => $e->getMessage()]);
        }
    }

    if (!$authenticated) {
        $attempts[] = $now;
        $_SESSION['admin_login_attempts'] = $attempts;
        return ['success' => false, 'message' => 'Invalid username or password.'];
    }

    unset($_SESSION['admin_login_attempts']);
    session_regenerate_id(true);

    $_SESSION['admin_logged_in'] = true;
    $_SESSION['admin_id'] = $adminId;
    $_SESSION['admin_username'] = $username;
    $_SESSION['admin_role'] = $role;

    logAdminActivity($adminId, 'login', 'admin', $adminId, 'Admin logged in');

    return ['success' => true, 'message' => 'Login successful.'];
}

function logoutAdmin(): void
{
    $adminId = $_SESSION['admin_id'] ?? null;
    logAdminActivity($adminId, 'logout', 'admin', $adminId, 'Admin logged out');

    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
}

function logAdminActivity(?int $adminId, string $action, ?string $entityType = null, ?int $entityId = null, ?string $details = null): void
{
    try {
        $pdo = getDbConnection();
        $stmt = $pdo->prepare(
            'INSERT INTO admin_activity_logs (admin_id, action, entity_type, entity_id, details, ip_address)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$adminId, $action, $entityType, $entityId, $details, getClientIp()]);
    } catch (Throwable $e) {
        // Non-blocking
    }
}
