<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/bootstrap.php';
require_once BASE_PATH . '/includes/auth.php';

logoutAdmin();
header('Location: /admin/login.php');
exit;
