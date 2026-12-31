<?php
/**
 * Site header — exact homepage header and <head> assets, reused by every public page.
 *
 * Expected variables (all optional):
 *   $pageTitle       string  <title>
 *   $pageDescription string  meta description
 *   $bodyClass       string  body class (default: music-launch-page)
 *   $bodyAttrs       array   extra body attributes, e.g. ['data-thankyou' => 'masterclass']
 *   $pageStyles      array   extra stylesheet hrefs
 *   $pageVendorStylesBefore array  vendor stylesheets loaded before Font Awesome (e.g. Swiper/AOS on the homepage)
 *   $preloadImages   array   image URLs to preload
 *   $logoHref        string  logo link (default: '/')
 *   $headerCtaHref   string  header button link (default: '/music/masterclass-register.php')
 *   $headerCtaLabel  string  header button label (default: 'Register Free')
 */
declare(strict_types=1);

$pageTitle = $pageTitle ?? 'Jovens Academy';
$pageDescription = $pageDescription ?? 'Jovens Academy — Music Production and Mixing & Mastering courses and free masterclasses.';
$bodyClass = $bodyClass ?? 'music-launch-page';
$bodyAttrs = $bodyAttrs ?? [];
$pageStyles = $pageStyles ?? [];
$pageVendorStylesBefore = $pageVendorStylesBefore ?? [];
$preloadImages = $preloadImages ?? [];
$logoHref = $logoHref ?? '/';
$headerCtaHref = $headerCtaHref ?? '/music/masterclass-register.php';
$headerCtaLabel = $headerCtaLabel ?? 'Register Free';

$bodyAttrString = '';
foreach ($bodyAttrs as $attrName => $attrValue) {
    $bodyAttrString .= ' ' . e($attrName) . '="' . e($attrValue) . '"';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?></title>
    <meta name="description" content="<?= e($pageDescription) ?>">
    <link rel="icon" type="image/svg+xml" href="/images/jovens-academy-logo.svg">

    <!-- Fonts and libraries are bundled locally in vendor/ (no CDN needed) -->
    <link rel="stylesheet" href="/vendor/fonts/fonts.css">
    <link rel="stylesheet" href="/vendor/bootstrap/bootstrap.min.css">
<?php foreach ($pageVendorStylesBefore as $vendorStyleHref): ?>
    <link rel="stylesheet" href="<?= e($vendorStyleHref) ?>">
<?php endforeach; ?>
    <link rel="stylesheet" href="/vendor/fontawesome/css/all.min.css">

    <!-- Homepage styles (header + footer) -->
    <link rel="stylesheet" href="/css/music-launch-event.css">
<?php foreach ($pageStyles as $styleHref): ?>
    <link rel="stylesheet" href="<?= e($styleHref) ?>">
<?php endforeach; ?>
<?php foreach ($preloadImages as $preloadImage): ?>
    <link rel="preload" as="image" href="<?= e($preloadImage) ?>">
<?php endforeach; ?>
</head>
<body class="<?= e($bodyClass) ?>"<?= $bodyAttrString ?>>

<a class="music-launch-skip-link" href="#music-launch-main">Skip to content</a>

<!-- ================= HEADER (exact homepage header) ================= -->
<header class="music-launch-header-main">
    <div class="container-fluid music-launch-container">
        <div class="d-flex align-items-center justify-content-between music-launch-header-main__bar">
            <a href="<?= e($logoHref) ?>" class="music-launch-header-main__logo">
                <img src="/images/jovens-academy-logo.svg" class="img-fluid music-launch-header-main__logo-image" width="185" height="41" alt="Jovens Academy">
            </a>
            <!-- Figma's main navigation (Courses, Instructors, Webinars, FAQ) is a hidden layer, so no nav or mobile menu is shown. -->
            <a href="<?= e($headerCtaHref) ?>" class="music-launch-btn music-launch-btn--outline music-launch-header-main__cta">
                <?= e($headerCtaLabel) ?>
                <i class="fa-solid fa-arrow-right music-launch-btn__icon music-launch-btn__icon--diagonal" aria-hidden="true"></i>
            </a>
        </div>
    </div>
</header>
