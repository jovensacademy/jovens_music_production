<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/bootstrap.php';
require_once BASE_PATH . '/includes/auth.php';

if (isAdminLoggedIn()) {
    header('Location: /admin/dashboard.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Security token expired. Please refresh and try again.';
    } else {
        $username = sanitizeText($_POST['username'] ?? '', 100);
        $password = (string) ($_POST['password'] ?? '');
        $res = attemptAdminLogin($username, $password);
        if ($res['success']) {
            header('Location: /admin/dashboard.php');
            exit;
        }
        $error = $res['message'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login | Jovens Academy</title>
    <link rel="stylesheet" href="/vendor/bootstrap/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="/assets/css/forms.css">
</head>
<body class="ja-form-page d-flex align-items-center justify-content-center py-5">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-5 col-lg-4">
                <div class="ja-card p-4 p-md-5">
                    <div class="text-center mb-4">
                        <p class="ja-eyebrow mb-1">Jovens Academy</p>
                        <h1 class="h3 text-white fw-bold">Admin Portal</h1>
                    </div>

                    <?php if ($error !== ''): ?>
                        <div class="alert alert-danger py-2 small"><?= e($error) ?></div>
                    <?php endif; ?>

                    <form method="POST" action="/admin/login.php" novalidate>
                        <?= csrfField() ?>
                        <div class="mb-3">
                            <label for="username" class="form-label ja-label">Username</label>
                            <input type="text" class="form-control ja-input" id="username" name="username" required autofocus>
                        </div>
                        <div class="mb-4">
                            <label for="password" class="form-label ja-label">Password</label>
                            <input type="password" class="form-control ja-input" id="password" name="password" required>
                        </div>
                        <button type="submit" class="btn ja-btn-gold w-100">
                            <i class="fa-solid fa-right-to-bracket me-2"></i> Sign In
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
