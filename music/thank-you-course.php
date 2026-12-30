<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/bootstrap.php';

$flash = $_SESSION['thankyou_course'] ?? null;
if (!$flash || !is_array($flash)) {
    header('Location: /music/course-application.php');
    exit;
}
unset($_SESSION['thankyou_course']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Application Received | Jovens Academy</title>
    <link rel="stylesheet" href="/vendor/fonts/fonts.css">
    <link rel="stylesheet" href="/vendor/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="/vendor/fontawesome/css/all.min.css">
    <link rel="stylesheet" href="/css/music-launch-event.css">
    <link rel="stylesheet" href="/assets/css/forms.css">
</head>
<body class="ja-form-page" data-thankyou="course">
    <header class="music-launch-header-main">
        <div class="container-fluid music-launch-container">
            <div class="d-flex align-items-center justify-content-between music-launch-header-main__bar">
                <a href="/music-launch-event.html" class="music-launch-header-main__logo">
                    <img src="/images/jovens-academy-logo.svg" class="img-fluid music-launch-header-main__logo-image" width="185" height="41" alt="Jovens Academy">
                </a>
                <a href="/music/masterclass-register.php" class="music-launch-btn music-launch-btn--outline music-launch-header-main__cta">
                    Book a Trial
                    <i class="fa-solid fa-arrow-right music-launch-btn__icon music-launch-btn__icon--diagonal" aria-hidden="true"></i>
                </a>
            </div>
        </div>
    </header>

    <main class="container py-5">
        <div class="row justify-content-center">
            <div class="col-lg-7">
                <div class="ja-card p-4 p-md-5 text-center">
                    <div class="mb-3">
                        <span class="d-inline-flex align-items-center justify-content-center rounded-circle" style="width:64px;height:64px;background:rgba(212,168,83,.15);border:1px solid #d4a853;color:#f0c97d;font-size:1.75rem;">
                            <i class="fa-solid fa-check"></i>
                        </span>
                    </div>
                    <h1 class="ja-hero-title mb-2" style="font-size: clamp(1.9rem, 3.2vw, 2.5rem);">
                        Application <span class="ja-text-gold">received!</span>
                    </h1>
                    <p class="text-secondary mb-4">
                        Thank you, <strong class="text-white"><?= e($flash['name'] ?? 'Applicant') ?></strong>. We have received your application for <strong class="text-white"><?= e($flash['course'] ?? 'Music Production') ?></strong>. Our admissions advisor will contact you shortly.
                    </p>
                    <div class="d-flex flex-wrap justify-content-center gap-3">
                        <a href="/music-launch-event.html" class="ja-btn-submit text-decoration-none">
                            Back to Home <span>&rarr;</span>
                        </a>
                        <a href="/music-launch-event.html#music-launch-courses" class="ja-btn-trial">
                            Explore Courses
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <footer class="music-launch-footer-main">
        <div class="container-fluid music-launch-container">
            <div class="d-flex flex-column flex-md-row justify-content-between music-launch-footer-main__bottom">
                <p>&copy; Copyright 2024, All Rights Reserved</p>
                <p class="music-launch-footer-main__legal"><a href="#">Privacy Policy</a><a href="#">Terms &amp; Conditions</a></p>
            </div>
        </div>
    </footer>

    <script>
    if (typeof gtag === 'function') {
        gtag('event', 'course_application_success', {
            course: <?= json_encode($flash['course'] ?? '') ?>
        });
    }
    </script>
</body>
</html>
