<?php
/**
 * Admin login — uses the exact homepage header/footer shell with the admin dark/gold card.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/bootstrap.php';

if (admin_user()) {
    redirect('/admin/dashboard.php');
}

$error = '';
$identifier = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $identifier = input_str($_POST, 'identifier', 190);
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

    if (!csrf_verify()) {
        $error = 'Your session has expired. Please try again.';
    } elseif ($identifier === '' || $password === '') {
        $error = 'Enter your username or email and password.';
    } else {
        $result = admin_attempt_login($identifier, $password);
        if ($result['ok']) {
            redirect('/admin/dashboard.php');
        }
        $error = $result['message'];
        if ($result['code'] === 'locked') {
            http_response_code(429);
            header('Retry-After: ' . max(1, (int) $result['retry_after']));
        } elseif ($result['code'] === 'db_unavailable') {
            http_response_code(503);
        } else {
            http_response_code(422);
        }
    }
}

$pageTitle = 'Admin Login | Jovens Academy';
$pageDescription = 'Jovens Academy administration sign in.';
$bodyClass = 'music-launch-page';
$pageStyles = ['/assets/css/admin.css'];
$headerCtaHref = '/music/masterclass-register.php';
$headerCtaLabel = 'Book a Trial';

require BASE_PATH . '/includes/header.php';
?>

<main id="music-launch-main" class="adm-login-main">
    <div class="adm-login-card">
        <div class="adm-login-card__icon" aria-hidden="true"><i class="fa-solid fa-lock"></i></div>
        <h1 class="adm-login-card__title">Admin Login</h1>
        <p class="adm-login-card__sub">Sign in to manage masterclass registrations and course applications.</p>

        <?php if ($error !== ''): ?>
        <div class="adm-alert adm-alert--error" role="alert" style="margin-bottom:18px">
            <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
            <span><?= e($error) ?></span>
        </div>
        <?php endif; ?>

        <form method="post" action="/admin/login.php" novalidate>
            <?= csrf_field() ?>
            <div class="adm-field">
                <label for="identifier">Username or email</label>
                <input class="adm-input" type="text" id="identifier" name="identifier" value="<?= e($identifier) ?>" autocomplete="username" maxlength="190" required autofocus>
            </div>
            <div class="adm-field">
                <label for="password">Password</label>
                <input class="adm-input" type="password" id="password" name="password" autocomplete="current-password" maxlength="200" required>
            </div>
            <button type="submit" class="adm-btn adm-btn--gold">Sign in <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></button>
        </form>

        <p class="adm-login-card__foot"><a href="/">← Back to website</a></p>
    </div>
</main>

<?php require BASE_PATH . '/includes/footer.php'; ?>
