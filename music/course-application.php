<?php
/**
 * /music/course-application.php — Course application
 * Single rounded card: studio hero banner + two-column form (ported from course-application.html).
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/bootstrap.php';

$flash = $_SESSION['form_flash']['course'] ?? null;
unset($_SESSION['form_flash']['course']);
$errors = is_array($flash['errors'] ?? null) ? $flash['errors'] : [];
$old = is_array($flash['old'] ?? null) ? $flash['old'] : [];

$oldStr = static function (string $key, string $default = '') use ($old): string {
    return isset($old[$key]) && is_string($old[$key]) ? $old[$key] : $default;
};

$selectedCountry = canonical_country($oldStr('country', 'India')) ?? 'India';
$selectedTz = $oldStr('timezone', 'Asia/Kolkata');
if (!is_valid_timezone($selectedTz)) {
    $selectedTz = 'Asia/Kolkata';
}
$selectedCourse = $oldStr('course_opted');
if ($selectedCourse === '' && isset($_GET['course']) && is_string($_GET['course'])) {
    $q = strtolower($_GET['course']);
    if (str_contains($q, 'mix') || str_contains($q, 'master')) {
        $selectedCourse = 'Mixing & Mastering';
    } elseif (str_contains($q, 'music') || str_contains($q, 'production')) {
        $selectedCourse = 'Music Production';
    }
}
if (!in_array($selectedCourse, COURSE_OPTIONS, true)) {
    $selectedCourse = '';
}

$maxDob = (new DateTimeImmutable('today'))->modify('-5 years')->format('Y-m-d');
$minDob = (new DateTimeImmutable('today'))->modify('-100 years')->format('Y-m-d');
$hasFormAlert = !empty($errors);

$pageTitle = 'Course Application | Jovens Academy';
$pageDescription = 'Apply for the Jovens Academy Music Production or Mixing & Mastering course.';
$bodyClass = 'music-launch-page ja-ca-page';
$headerCtaLabel = 'Book a Trial';
$headerCtaHref = '/music/masterclass-register.php';
$pageStyles = ['/assets/css/forms.css', '/assets/css/course-application.css'];
$pageScripts = [
    ['src' => '/assets/js/form-validation.js', 'defer' => true],
];

$field = static function (string $name) use ($errors): string {
    return isset($errors[$name]) ? ' aria-invalid="true" aria-describedby="err-' . $name . '"' : '';
};
$err = static function (string $name) use ($errors): string {
    return '<p class="ja-error" id="err-' . $name . '" data-error-for="' . $name . '"'
        . (isset($errors[$name]) ? '' : ' hidden') . '>' . e($errors[$name] ?? '') . '</p>';
};

require BASE_PATH . '/includes/header.php';
?>
<main id="music-launch-main" class="ja-ca-main">
    <div class="ja-ca-card" id="form">
        <div class="ja-ca-hero">
            <h1>Course <span class="ja-ca-grad">application</span></h1>
            <p>Apply for Music Production or Mix Production.</p>
        </div>

        <form class="ja-ca-form" id="courseForm" method="post" action="/api/course-submit.php" data-ja-form data-form-type="course" novalidate>
            <input type="hidden" name="timezone" id="timezoneSelect" value="<?= e($selectedTz) ?>">
            <input type="hidden" id="latitude" name="latitude" value="<?= e($oldStr('latitude')) ?>">
            <input type="hidden" id="longitude" name="longitude" value="<?= e($oldStr('longitude')) ?>">
            <input type="hidden" id="locationSource" name="location_source" value="manual">
            <?= csrf_field() ?>

            <div class="ja-form-alert" data-form-alert role="alert"<?= $hasFormAlert ? '' : ' hidden' ?>><?= e($errors['_form'] ?? 'Please correct the highlighted fields.') ?></div>

            <div class="ja-hp" aria-hidden="true">
                <label for="website">Website</label>
                <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
            </div>

            <div class="ja-ca-grid">
                <div class="ja-ca-field">
                    <label for="fullName">Full name <span class="ja-ca-req">*</span></label>
                    <input type="text" id="fullName" name="full_name" value="<?= e($oldStr('full_name')) ?>" placeholder="Enter your full name" autocomplete="name" required maxlength="120"<?= $field('full_name') ?>>
                    <?= $err('full_name') ?>
                </div>

                <div class="ja-ca-field">
                    <label for="email">Email address <span class="ja-ca-req">*</span></label>
                    <input type="email" id="email" name="email" value="<?= e($oldStr('email')) ?>" placeholder="you@example.com" autocomplete="email" inputmode="email" required maxlength="190"<?= $field('email') ?>>
                    <?= $err('email') ?>
                </div>

                <div class="ja-ca-field">
                    <label for="phone">Phone number <span class="ja-ca-req">*</span></label>
                    <input type="tel" id="phone" name="phone" value="<?= e($oldStr('phone')) ?>" placeholder="Include your country code" autocomplete="tel" inputmode="tel" required maxlength="25"<?= $field('phone') ?>>
                    <?= $err('phone') ?>
                </div>

                <div class="ja-ca-field">
                    <label for="dob">Date of birth <span class="ja-ca-req">*</span></label>
                    <input type="date" id="dob" name="dob" value="<?= e($oldStr('dob')) ?>" min="<?= e($minDob) ?>" max="<?= e($maxDob) ?>" autocomplete="bday" required<?= $field('dob') ?>>
                    <?= $err('dob') ?>
                </div>

                <div class="ja-ca-field">
                    <label for="country">Country <span class="ja-ca-req">*</span></label>
                    <select id="country" name="country" required<?= $field('country') ?>>
                        <option value="India"<?= $selectedCountry === 'India' ? ' selected' : '' ?>>India</option>
                        <option value="USA"<?= $selectedCountry === 'USA' ? ' selected' : '' ?>>United States</option>
                        <option value="Canada"<?= $selectedCountry === 'Canada' ? ' selected' : '' ?>>Canada</option>
                    </select>
                    <?= $err('country') ?>
                </div>

                <div class="ja-ca-field">
                    <label for="specialization">Specialization <span class="ja-ca-req">*</span></label>
                    <input type="text" id="specialization" name="specialization" value="<?= e($oldStr('specialization')) ?>" placeholder="e.g. Beatmaking, sound design" list="specializationList" autocomplete="off" required maxlength="100"<?= $field('specialization') ?>>
                    <datalist id="specializationList">
                        <?php foreach (SPECIALIZATIONS as $spec): ?>
                            <option value="<?= e($spec) ?>"></option>
                        <?php endforeach; ?>
                    </datalist>
                    <?= $err('specialization') ?>
                </div>

                <div class="ja-ca-field ja-ca-field--full">
                    <label for="courseOpted">Course opted for <span class="ja-ca-req">*</span></label>
                    <select id="courseOpted" name="course_opted" required<?= $field('course_opted') ?>>
                        <option value="" disabled<?= $selectedCourse === '' ? ' selected' : '' ?> hidden>Select your course</option>
                        <?php foreach (COURSE_OPTIONS as $course): ?>
                            <option value="<?= e($course) ?>"<?= $selectedCourse === $course ? ' selected' : '' ?>><?= e($course) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= $err('course_opted') ?>
                </div>

                <div class="ja-ca-field ja-ca-field--full">
                    <label for="message">Message</label>
                    <textarea id="message" name="message" rows="3" maxlength="1000" placeholder="Tell us about your musical background, goals, or any questions (optional)"<?= $field('message') ?>><?= e($oldStr('message')) ?></textarea>
                    <?= $err('message') ?>
                </div>
            </div>

            <div class="ja-ca-foot">
                <span><span class="ja-ca-req">*</span> Required fields</span>
                <button type="submit" class="ja-ca-submit">
                    Submit application <span class="ja-btn-submit__arrow" aria-hidden="true">&#8594;</span>
                </button>
            </div>
        </form>
    </div>
</main>
<?php require BASE_PATH . '/includes/footer.php'; ?>
