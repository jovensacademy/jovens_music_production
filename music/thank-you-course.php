<?php
/**
 * /music/thank-you-course.php — Static Course application confirmation.
 * Separate URL preserved for conversion tracking; renders static confirmation on HTTP 200
 * with no dynamic user data or query token dependency.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/bootstrap.php';

// Clear any legacy flash data if present
unset($_SESSION['thankyou_course']);

$pageTitle = 'Application Received | Jovens Academy';
$pageDescription = 'Thank you for applying to Jovens Academy.';
$headerCtaLabel = 'Book a Trial';
$headerCtaHref = '/music/masterclass-register.php';
$pageStyles = ['/assets/css/forms.css'];
$pageScripts = [['src' => '/assets/js/thank-you.js', 'defer' => true]];
$bodyAttrs = [
    'data-thankyou' => 'course',
];

require BASE_PATH . '/includes/header.php';
?>
<main id="music-launch-main" class="ja-main">
    <div class="ja-container">
        <section class="ja-thanks">
            <div class="ja-thanks-card">
                <div class="ja-thanks-card__icon" aria-hidden="true"><i class="fa-solid fa-check"></i></div>
                <h1 class="ja-thanks-card__title">Application received!</h1>
                <p class="ja-thanks-card__lead">
                    Thank you for your course application. Our team will contact you within 24 hours.
                </p>

                <div class="ja-thanks-actions">
                    <a class="ja-btn-submit ja-btn-submit--link" href="/">Back to Home</a>
                </div>
            </div>
        </section>
    </div>
</main>
<?php require BASE_PATH . '/includes/footer.php'; ?>
