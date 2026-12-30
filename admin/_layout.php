<?php
declare(strict_types=1);

function renderAdminHeader(string $title, string $activeNav): void
{
    $admin = getCurrentAdmin();
    $navItems = [
        'dashboard'         => ['Dashboard Overview', '/admin/dashboard.php', 'fa-gauge'],
        'enquiries'         => ['Masterclass Enquiries', '/admin/enquiries.php', 'fa-users'],
        'applications'      => ['Course Applications', '/admin/applications.php', 'fa-graduation-cap'],
        'masterclasses'     => ['Masterclasses', '/admin/masterclasses.php', 'fa-music'],
        'country_schedules' => ['Country Schedules', '/admin/country-schedules.php', 'fa-globe'],
        'settings'          => ['Sync & Settings', '/admin/settings.php', 'fa-gear'],
    ];
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title) ?> | Jovens Academy Admin</title>
    <link rel="stylesheet" href="/vendor/bootstrap/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        body { background: #0b0907; color: #f5efe6; font-family: system-ui, -apple-system, sans-serif; }
        .ja-sidebar { background: #14100b; border-right: 1px solid rgba(255,211,154,.18); min-height: 100vh; }
        .ja-nav-link { color: #c4b7a6; border-radius: 8px; padding: .6rem .9rem; display: flex; align-items: center; gap: .65rem; text-decoration: none; font-size: .92rem; }
        .ja-nav-link:hover, .ja-nav-link.active { background: rgba(255,211,154,.12); color: #ffd39a; }
        .ja-panel { background: #15110c; border: 1px solid rgba(255,211,154,.18); border-radius: 14px; }
        .table-dark-ja { --bs-table-bg: transparent; --bs-table-color: #f5efe6; --bs-table-border-color: rgba(255,211,154,.14); }
        .form-control, .form-select { background: #1c1610; border-color: rgba(255,211,154,.22); color: #f5efe6; }
        .form-control:focus, .form-select:focus { background: #1c1610; color: #fff; border-color: #ffd39a; box-shadow: none; }
    </style>
</head>
<body>
<div class="container-fluid">
    <div class="row">
        <aside class="col-lg-2 ja-sidebar p-3 d-flex flex-column">
            <div class="mb-4 px-2">
                <div class="text-warning fw-bold small text-uppercase">Jovens Academy</div>
                <div class="fs-6 fw-semibold text-white">Music Admin</div>
            </div>
            <nav class="nav flex-column gap-1 flex-grow-1">
                <?php foreach ($navItems as $key => [$label, $url, $icon]): ?>
                    <a class="ja-nav-link <?= $activeNav === $key ? 'active' : '' ?>" href="<?= e($url) ?>">
                        <i class="fa-solid <?= e($icon) ?> fa-fw"></i> <?= e($label) ?>
                    </a>
                <?php endforeach; ?>
            </nav>
            <div class="pt-3 border-top border-secondary-subtle mt-3">
                <div class="small text-secondary mb-2 px-2">Signed in as <strong class="text-light"><?= e($admin['username']) ?></strong></div>
                <a class="ja-nav-link text-danger" href="/admin/logout.php">
                    <i class="fa-solid fa-right-from-bracket fa-fw"></i> Logout
                </a>
            </div>
        </aside>
        <main class="col-lg-10 p-4">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h1 class="h4 fw-bold mb-0 text-white"><?= e($title) ?></h1>
                <a href="/music-launch-event.html" target="_blank" class="btn btn-sm btn-outline-warning">View Live Site</a>
            </div>
    <?php
}

function renderAdminFooter(): void
{
    ?>
        </main>
    </div>
</div>
<script src="/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
</body>
</html>
    <?php
}
