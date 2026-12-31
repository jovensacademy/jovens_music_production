<?php
/**
 * /music/thank-you-masterclass.php — Static Masterclass registration confirmation.
 * Separate URL preserved for conversion tracking; renders static confirmation on HTTP 200
 * with no dynamic user data, timezone conversion blocks, or calendar links.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/bootstrap.php';

// Clear any legacy flash data if present
unset($_SESSION['thankyou_masterclass']);

$pageTitle = 'Registration Confirmed | Jovens Academy';
$pageDescription = 'Thank you for registering for the Jovens Academy Music Production Masterclass.';
$headerCtaLabel = 'Book a Trial';
$headerCtaHref = '/music/masterclass-register.php';
$pageStyles = ['/assets/css/forms.css'];
$pageScripts = [['src' => '/assets/js/thank-you.js', 'defer' => true]];
$bodyAttrs = [
    'data-thankyou' => 'masterclass',
];

require BASE_PATH . '/includes/header.php';
?>
<main id="music-launch-main" class="ja-main">
    <div class="ja-container">
        <section class="ja-thanks">
            <div class="ja-thanks-card">
                <div class="ja-thanks-card__icon" aria-hidden="true"><i class="fa-solid fa-check"></i></div>
                <h1 class="ja-thanks-card__title">Thank you for registering!</h1>
                <p class="ja-thanks-card__lead">
                    Thank you for your masterclass registration. Our team will contact you within 24 hours with your session joining details.
                </p>

                <div class="ja-thanks-actions">
                    <a class="ja-btn-submit ja-btn-submit--link" href="/">Back to Home</a>
                </div>
            </div>
        </section>
    </div>
</main>
<?php require BASE_PATH . '/includes/footer.php'; ?>
