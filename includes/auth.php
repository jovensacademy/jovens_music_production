<?php
/**
 * Admin authentication: password_verify login, brute-force lockout, session, activity log.
 */
declare(strict_types=1);

/** Dummy hash used to equalise timing when the account does not exist. */
const AUTH_DUMMY_HASH = '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';

/** Current logged-in admin row (or null). */
function admin_user(): ?array
{
    static $cached = false;
    static $user = null;
    if ($cached) {
        return $user;
    }
    $cached = true;
    $id = $_SESSION['admin_id'] ?? null;
    if (!is_int($id) && !(is_string($id) && ctype_digit($id))) {
        return null;
    }
    try {
        $stmt = db()->prepare('SELECT id, username, email, is_active, last_login_at, created_at FROM admins WHERE id = ? AND is_active = 1');
        $stmt->execute([(int) $id]);
        $row = $stmt->fetch();
    } catch (Throwable $e) {
        log_app_error('admin_user lookup failed', ['error' => $e->getMessage()]);
        return null;
    }
    $user = $row ?: null;
    return $user;
}

/** Require a logged-in admin with a valid bound session; otherwise redirect to login. */
function require_admin(): array
{
    $admin = admin_user();
    if (!$admin) {
        unset($_SESSION['admin_id'], $_SESSION['admin_ua']);
        redirect('/admin/login.php');
    }
    if (!admin_session_valid()) {
        admin_logout();
        redirect('/admin/login.php');
    }
    return $admin;
}

/** Whether the admin session came from the same browser fingerprint (basic session binding). */
function admin_session_valid(): bool
{
    $admin = admin_user();
    if (!$admin) {
        return false;
    }
    $ua = hash('sha256', user_agent());
    if (!isset($_SESSION['admin_ua'])) {
        $_SESSION['admin_ua'] = $ua;
    }
    return hash_equals($_SESSION['admin_ua'], $ua);
}

/** Number of failed attempts for this IP + identifier inside the lockout window. */
function admin_login_failures(string $ip, string $identifier): array
{
    $windowMinutes = max(1, env_int('LOGIN_LOCKOUT_MINUTES', 15));
    $maxAttempts = max(1, env_int('LOGIN_MAX_ATTEMPTS', 5));
    $cutoff = gmdate('Y-m-d H:i:s', time() - $windowMinutes * 60);

    $stmt = db()->prepare(
        'SELECT COUNT(*) AS c, MIN(attempted_at) AS first_at FROM login_attempts
         WHERE ip_address = ? AND username = ? AND success = 0 AND attempted_at >= ?'
    );
    $stmt->execute([$ip, strtolower($identifier), $cutoff]);
    $row = $stmt->fetch() ?: ['c' => 0, 'first_at' => null];
    $count = (int) $row['c'];

    // Separate IP-wide cap (stops username spraying across many accounts).
    $ipMax = $maxAttempts * 4;
    $stmtIp = db()->prepare(
        'SELECT COUNT(*) AS c, MIN(attempted_at) AS first_at FROM login_attempts
         WHERE ip_address = ? AND success = 0 AND attempted_at >= ?'
    );
    $stmtIp->execute([$ip, $cutoff]);
    $ipRow = $stmtIp->fetch() ?: ['c' => 0, 'first_at' => null];
    $ipCount = (int) $ipRow['c'];

    $locked = $count >= $maxAttempts || $ipCount >= $ipMax;
    $firstAt = $count >= $maxAttempts ? $row['first_at'] : $ipRow['first_at'];
    $retryAfter = 0;
    if ($locked && $firstAt) {
        $retryAfter = max(60, (strtotime($firstAt . ' UTC') + $windowMinutes * 60) - time());
    }
    return [
        'locked'      => $locked,
        'count'       => $count,
        'remaining'   => max(0, $maxAttempts - $count),
        'retry_after' => $retryAfter,
    ];
}

/** Record one login attempt. */
function admin_log_login_attempt(string $ip, string $identifier, bool $success): void
{
    db()->prepare('INSERT INTO login_attempts (ip_address, username, success, attempted_at) VALUES (?, ?, ?, ?)')
        ->execute([$ip, strtolower(mb_substr($identifier, 0, 190)), $success ? 1 : 0, now_utc()]);
}

/**
 * Attempt admin login.
 *
 * @return array{ok:bool,code:string,message:string,retry_after:int}
 */
function admin_attempt_login(string $identifier, string $password): array
{
    $ip = client_ip();
    $identifier = trim($identifier);

    try {
        $state = admin_login_failures($ip, $identifier);
        if ($state['locked']) {
            $mins = (int) ceil($state['retry_after'] / 60);
            admin_log_login_attempt($ip, $identifier, false);
            return [
                'ok' => false,
                'code' => 'locked',
                'message' => "Too many failed attempts. Please try again in {$mins} minute" . ($mins === 1 ? '' : 's') . '.',
                'retry_after' => $state['retry_after'],
            ];
        }

        $stmt = db()->prepare('SELECT * FROM admins WHERE username = ? OR email = ? LIMIT 1');
        $stmt->execute([$identifier, $identifier]);
        $admin = $stmt->fetch();

        $hash = $admin['password_hash'] ?? AUTH_DUMMY_HASH;
        $verified = password_verify($password, $hash);

        if (!$admin || !$verified || (int) $admin['is_active'] !== 1) {
            admin_log_login_attempt($ip, $identifier, false);
            $remaining = admin_login_failures($ip, $identifier);
            $msg = 'Invalid username/email or password.';
            if ($remaining['remaining'] > 0 && $remaining['remaining'] <= 2) {
                $msg .= ' ' . $remaining['remaining'] . ' attempt' . ($remaining['remaining'] === 1 ? '' : 's') . ' left before lockout.';
            }
            return ['ok' => false, 'code' => 'invalid', 'message' => $msg, 'retry_after' => 0];
        }

        // Success: rehash if the default cost changed, regenerate session, rotate CSRF token.
        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            db()->prepare('UPDATE admins SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($password, PASSWORD_DEFAULT), (int) $admin['id']]);
        }
        session_regenerate_id(true);
        $_SESSION['admin_id'] = (int) $admin['id'];
        $_SESSION['admin_ua'] = hash('sha256', user_agent());
        csrf_rotate();

        $pdo = db();
        $pdo->prepare('UPDATE admins SET last_login_at = ? WHERE id = ?')->execute([now_utc(), (int) $admin['id']]);
        $pdo->prepare('DELETE FROM login_attempts WHERE ip_address = ? AND username = ? AND success = 0')
            ->execute([$ip, strtolower($identifier)]);
        admin_log_login_attempt($ip, $identifier, true);
        admin_log_activity((int) $admin['id'], 'login', 'admin', (int) $admin['id']);

        return ['ok' => true, 'code' => 'ok', 'message' => 'Logged in.', 'retry_after' => 0];
    } catch (Throwable $e) {
        log_app_error('admin_attempt_login database failure', ['error' => $e->getMessage()]);
        $isLocal = strtolower((string) env('APP_ENV', 'production')) === 'local';
        return [
            'ok' => false,
            'code' => 'db_unavailable',
            'message' => $isLocal
                ? 'Database connection failed. Please ensure MySQL/MariaDB is running on ' . (string) env('DB_HOST', '127.0.0.1') . ':' . (string) env('DB_PORT', '3306') . '.'
                : 'Sign-in is temporarily unavailable. Please try again in a moment.',
            'retry_after' => 0,
        ];
    }
}

/** Destroy the admin session completely. */
function admin_logout(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], (bool) $p['secure'], (bool) $p['httponly']);
    }
    session_destroy();
}

/** Write an admin activity log entry. */
function admin_log_activity(?int $adminId, string $action, ?string $entity = null, ?int $entityId = null, array $meta = []): void
{
    try {
        db()->prepare(
            'INSERT INTO admin_activity_logs (admin_id, action, entity, entity_id, meta_json, ip_address, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $adminId,
            mb_substr($action, 0, 80),
            $entity !== null ? mb_substr($entity, 0, 60) : null,
            $entityId,
            $meta ? json_encode($meta, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null,
            client_ip(),
            now_utc(),
        ]);
    } catch (Throwable $e) {
        log_app_error('activity log failed', ['error' => $e->getMessage()]);
    }
}
