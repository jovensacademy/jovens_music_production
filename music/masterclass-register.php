<?php
/**
 * /music/masterclass-register.php — Register for the Masterclass
 * Two-column layout (gold-bordered info panel + form card) inside the exact homepage header/footer.
 * Masterclass sessions are read live from masterclass_sessions (grouped India / USA / Canada).
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/bootstrap.php';

$flash = $_SESSION['form_flash']['masterclass'] ?? null;
unset($_SESSION['form_flash']['masterclass']);
$errors = is_array($flash['errors'] ?? null) ? $flash['errors'] : [];
$old = is_array($flash['old'] ?? null) ? $flash['old'] : [];

$oldStr = static function (string $key, string $default = '') use ($old): string {
    return isset($old[$key]) && is_string($old[$key]) ? $old[$key] : $default;
};

// States per canonical country (for the State dropdown).
$statesByCountry = ['India' => [], 'USA' => [], 'Canada' => []];
try {
    $rows = db()->query(
        'SELECT c.code AS country_code, s.name FROM states s INNER JOIN countries c ON c.id = s.country_id ORDER BY s.name ASC'
    )->fetchAll();
    foreach ($rows as $r) {
        $key = country_for_code((string) $r['country_code']);
        if ($key !== null) {
            $statesByCountry[$key][] = (string) $r['name'];
        }
    }
    $groups = fetch_upcoming_sessions_grouped();
} catch (Throwable $e) {
    log_app_error('masterclass page load failed', ['error' => $e->getMessage()]);
    $groups = [];
}

$allSessions = [];
foreach ($groups as $group) {
    foreach ($group['sessions'] as $s) {
        $allSessions[] = $s;
    }
}

$selectedCountry = canonical_country($oldStr('country', 'India')) ?? 'India';
$selectedTz = $oldStr('timezone', 'Asia/Kolkata');
if (!is_valid_timezone($selectedTz)) {
    $selectedTz = 'Asia/Kolkata';
}
$oldSessionId = input_int($old, 'masterclass_session_id');
$selectedSession = null;
foreach ($allSessions as $s) {
    if ($oldSessionId !== null && $s['id'] === $oldSessionId) {
        $selectedSession = $s;
        break;
    }
}
if ($selectedSession === null) {
    foreach ($allSessions as $s) {
        if ($s['country'] === $selectedCountry) {
            $selectedSession = $s;
            break;
        }
    }
}
if ($selectedSession === null && $allSessions) {
    $selectedSession = $allSessions[0];
    $selectedCountry = $selectedSession['country'];
}

$specializations = SPECIALIZATIONS;
$phoneCc = $oldStr('phone_country_code', phone_code_for($selectedCountry));
if (!in_array($phoneCc, ['+91', '+1'], true)) {
    $phoneCc = phone_code_for($selectedCountry);
}
$locationSource = $oldStr('location_source', 'manual');
if (!in_array($locationSource, ['gps', 'ip', 'manual'], true)) {
    $locationSource = 'manual';
}


// Waveform decoration for the Upcoming Masterclass card: thin bars, low on the
// left and rising into taller peaks on the right (matches the Figma artwork).
$waveBars = [];
for ($i = 0; $i < 46; $i++) {
    $ramp = $i / 45;
    $waveBars[] = max(6, min(100, (int) round(8 + 30 * $ramp + 62 * $ramp * abs(sin($i * 0.83) * cos($i * 0.27)))));
}

// Per-country helper text under "Choose a masterclass".
$sessionNotes = [
    'India'  => 'Select one upcoming session. All times are in India Standard Time (IST, UTC+5:30).',
    'USA'    => 'Select one upcoming session. Times are shown in each session’s US time zone.',
    'Canada' => 'Select one upcoming session. Times are shown in each session’s Canadian time zone.',
];

$infoDate = (string) ($selectedSession['display_date_long'] ?? '');
$infoTime = (string) ($selectedSession['display_time'] ?? '');

$pillCountryLabel = country_label($selectedCountry);
$pillPlaceParts = array_values(array_filter(
    [$oldStr('city'), $oldStr('state'), $pillCountryLabel],
    static fn(string $v): bool => trim($v) !== ''
));
$initialPillPlace = $pillPlaceParts ? implode(', ', $pillPlaceParts) : $pillCountryLabel;
$initialPillTz = LocationService::describeTimezone($selectedTz);
if ($initialPillTz === '') {
    $initialPillTz = $selectedTz;
}

$hasFormAlert = !empty($errors);

$pageTitle = 'Register for the Masterclass | Jovens Academy';
$pageDescription = 'Register free for the Jovens Academy Music Production Masterclass — live online sessions for India, USA and Canada.';
$pageStyles = ['/assets/css/forms.css'];
$headerCtaLabel = 'Book a Trial';
$headerCtaHref = '#form';
$pageScripts = [
    ['src' => '/assets/js/location-autofill.js', 'defer' => true],
    ['src' => '/assets/js/form-validation.js', 'defer' => true],
];
require BASE_PATH . '/includes/header.php';
?>
<main id="music-launch-main" class="ja-main ja-main--mc">
    <div class="ja-container">
        <div class="ja-mc-grid">

            <!-- ============ LEFT: editorial headline + upcoming card ============ -->
            <div class="ja-mc-intro">
                <h1 class="ja-mc-hero">
                    Your Music Production
                    <span class="music-launch-text-gradient">Journey Starts Here.</span>
                </h1>
                <p class="ja-mc-lead">
                    Join our FREE Music Production Masterclass at Jovens Academy and discover how to turn your musical ideas into professionally produced tracks.
                </p>

                <aside class="ja-upcoming" aria-label="Upcoming masterclass">
                    <span class="ja-upcoming__badge"><span class="ja-upcoming__dot" aria-hidden="true"></span>Upcoming Masterclass</span>
                    <h2 class="ja-upcoming__title" id="infoTitle"><?= e($selectedSession['title'] ?? 'Music Production Masterclass') ?></h2>

                    <?php if ($selectedSession): ?>
                        <ul class="ja-upcoming__meta">
                            <li><i class="fa-regular fa-calendar" aria-hidden="true"></i><span id="infoDate"><?= e($infoDate) ?></span></li>
                            <li><i class="fa-regular fa-clock" aria-hidden="true"></i><span id="infoTime"><?= e($infoTime) ?></span></li>
                        </ul>
                    <?php else: ?>
                        <p class="ja-upcoming__desc">New dates are being scheduled — register your interest and we’ll notify you.</p>
                    <?php endif; ?>

                    <p class="ja-upcoming__desc">
                        Learn the fundamentals of music production, from creating your first idea to producing, mixing and mastering your own track.
                    </p>
                    <p class="ja-upcoming__free">100% FREE · Register Now</p>

                    <div class="ja-upcoming__wave" aria-hidden="true">
                        <?php foreach ($waveBars as $h): ?><span style="height: <?= (int) $h ?>%"></span><?php endforeach; ?>
                    </div>
                </aside>
            </div>

            <!-- ============ RIGHT: registration form card ============ -->
            <div class="ja-mc-card" id="form">
                <div class="ja-mc-card__head">
                    <h2 class="ja-mc-card__title">Register for the Masterclass</h2>
                    <span class="ja-mc-card__badge">Free Masterclass</span>
                </div>
                <p class="ja-mc-card__help">Fill in your details to reserve your free spot.</p>

                <form id="masterclassForm" method="post" action="/api/masterclass-submit.php" data-ja-form data-form-type="masterclass" data-country-prefilled="<?= isset($old['country']) && is_string($old['country']) ? '1' : '0' ?>" novalidate>
                    <input type="hidden" name="timezone" id="timezoneSelect" value="<?= e($selectedTz) ?>">

                    <div class="ja-form-alert" data-form-alert role="alert"<?= $hasFormAlert ? '' : ' hidden' ?>><?= e($errors['_form'] ?? 'Please correct the highlighted fields.') ?></div>

                    <?= csrf_field() ?>

                    <!-- Honeypot (bots only) -->
                    <div class="ja-hp" aria-hidden="true">
                        <label for="website">Website</label>
                        <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
                    </div>

                    <input type="hidden" id="latitude" name="latitude" value="<?= e($oldStr('latitude')) ?>">
                    <input type="hidden" id="longitude" name="longitude" value="<?= e($oldStr('longitude')) ?>">
                    <input type="hidden" id="locationSource" name="location_source" value="<?= e($locationSource) ?>">

                    <div class="ja-grid">
                        <div class="ja-field">
                            <label for="fullName">Full name<span class="ja-req">*</span></label>
                            <input class="ja-input" type="text" id="fullName" name="full_name" value="<?= e($oldStr('full_name')) ?>" placeholder="Enter your full name" autocomplete="name" required maxlength="120"<?= isset($errors['full_name']) ? ' aria-invalid="true" aria-describedby="err-full_name"' : '' ?>>
                            <p class="ja-error" id="err-full_name" data-error-for="full_name"<?= isset($errors['full_name']) ? '' : ' hidden' ?>><?= e($errors['full_name'] ?? '') ?></p>
                        </div>

                        <div class="ja-field">
                            <label for="email">Email address<span class="ja-req">*</span></label>
                            <input class="ja-input" type="email" id="email" name="email" value="<?= e($oldStr('email')) ?>" placeholder="you@example.com" autocomplete="email" inputmode="email" required maxlength="190"<?= isset($errors['email']) ? ' aria-invalid="true" aria-describedby="err-email"' : '' ?>>
                            <p class="ja-error" id="err-email" data-error-for="email"<?= isset($errors['email']) ? '' : ' hidden' ?>><?= e($errors['email'] ?? '') ?></p>
                        </div>

                        <div class="ja-field">
                            <label for="phone">Phone number<span class="ja-req">*</span></label>
                            <div class="ja-input-group">
                                <select class="ja-select ja-select--cc" id="phoneCountryCode" name="phone_country_code" aria-label="Mobile country code">
                                    <option value="+91"<?= $phoneCc === '+91' ? ' selected' : '' ?>>+91</option>
                                    <option value="+1"<?= $phoneCc === '+1' ? ' selected' : '' ?>>+1</option>
                                </select>
                                <input class="ja-input" type="tel" id="phone" name="phone" value="<?= e($oldStr('phone')) ?>" placeholder="<?= $phoneCc === '+1' ? '212 555 0199' : '98765 43210' ?>" autocomplete="tel-national" inputmode="tel" required maxlength="20"<?= isset($errors['phone']) ? ' aria-invalid="true" aria-describedby="err-phone"' : '' ?>>
                            </div>
                            <p class="ja-error" id="err-phone" data-error-for="phone"<?= isset($errors['phone']) ? '' : ' hidden' ?>><?= e($errors['phone'] ?? ($errors['phone_country_code'] ?? '')) ?></p>
                        </div>

                        <div class="ja-field">
                            <label for="country">Country<span class="ja-req">*</span></label>
                            <select class="ja-select" id="country" name="country" required<?= isset($errors['country']) ? ' aria-invalid="true" aria-describedby="err-country"' : '' ?>>
                                <option value="India"<?= $selectedCountry === 'India' ? ' selected' : '' ?>>India</option>
                                <option value="USA"<?= $selectedCountry === 'USA' ? ' selected' : '' ?>>United States</option>
                                <option value="Canada"<?= $selectedCountry === 'Canada' ? ' selected' : '' ?>>Canada</option>
                            </select>
                            <p class="ja-error" id="err-country" data-error-for="country"<?= isset($errors['country']) ? '' : ' hidden' ?>><?= e($errors['country'] ?? '') ?></p>
                        </div>

                        <div class="ja-field">
                            <label for="stateSelect">State<span class="ja-req">*</span></label>
                            <select class="ja-select" id="stateSelect" name="state" required<?= isset($errors['state']) ? ' aria-invalid="true" aria-describedby="err-state"' : '' ?>>
                                <option value="">Select your state</option>
                                <?php foreach ($statesByCountry[$selectedCountry] as $stateName): ?>
                                    <option value="<?= e($stateName) ?>"<?= $oldStr('state') === $stateName ? ' selected' : '' ?>><?= e($stateName) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <p class="ja-error" id="err-state" data-error-for="state"<?= isset($errors['state']) ? '' : ' hidden' ?>><?= e($errors['state'] ?? '') ?></p>
                        </div>

                        <div class="ja-field">
                            <label for="city">City<span class="ja-req">*</span></label>
                            <input class="ja-input" type="text" id="city" name="city" value="<?= e($oldStr('city')) ?>" placeholder="Enter your city" autocomplete="address-level2" required maxlength="100"<?= isset($errors['city']) ? ' aria-invalid="true" aria-describedby="err-city"' : '' ?>>
                            <p class="ja-error" id="err-city" data-error-for="city"<?= isset($errors['city']) ? '' : ' hidden' ?>><?= e($errors['city'] ?? '') ?></p>
                        </div>

                        <div class="ja-field">
                            <label for="pincode">Pincode<span class="ja-req">*</span></label>
                            <input class="ja-input" type="text" id="pincode" name="pincode" value="<?= e($oldStr('pincode')) ?>" placeholder="Enter your pincode" autocomplete="postal-code" required maxlength="12"<?= isset($errors['pincode']) ? ' aria-invalid="true" aria-describedby="err-pincode"' : '' ?>>
                            <p class="ja-error" id="err-pincode" data-error-for="pincode"<?= isset($errors['pincode']) ? '' : ' hidden' ?>><?= e($errors['pincode'] ?? '') ?></p>
                        </div>

                        <div class="ja-field">
                            <label for="specialization">Specialization<span class="ja-req">*</span></label>
                            <input class="ja-input" type="text" id="specialization" name="specialization" value="<?= e($oldStr('specialization')) ?>" placeholder="e.g. Music Production" list="specializationList" autocomplete="off" required maxlength="100"<?= isset($errors['specialization']) ? ' aria-invalid="true" aria-describedby="err-specialization"' : '' ?>>
                            <datalist id="specializationList">
                                <?php foreach ($specializations as $spec): ?>
                                    <option value="<?= e($spec) ?>"></option>
                                <?php endforeach; ?>
                            </datalist>
                            <p class="ja-error" id="err-specialization" data-error-for="specialization"<?= isset($errors['specialization']) ? '' : ' hidden' ?>><?= e($errors['specialization'] ?? '') ?></p>
                        </div>

                        <!-- Compact detected location & timezone pill (below Pincode / Specialization) -->
                        <div class="ja-loc-pill ja-field--full" id="locPill" aria-live="polite">
                            <span class="ja-loc-pill__item ja-loc-pill__item--place">
                                <i class="fa-solid fa-location-dot" aria-hidden="true"></i>
                                <span id="locPillPlace"><?= e($initialPillPlace) ?></span>
                            </span>
                            <div class="ja-loc-pill__right">
                                <span class="ja-loc-pill__item ja-loc-pill__item--tz">
                                    <i class="fa-regular fa-clock" aria-hidden="true"></i>
                                    <span id="locPillTz"><?= e($initialPillTz) ?></span>
                                </span>
                                <button type="button" class="ja-loc-pill__btn" id="useLocationBtn" title="Detect using your browser location">
                                    <i class="fa-solid fa-location-crosshairs" aria-hidden="true"></i>
                                    <span id="useLocationLabel">Use current location</span>
                                </button>
                            </div>
                        </div>

                        <fieldset class="ja-mc-sessions ja-field--full"<?= isset($errors['masterclass_session_id']) ? ' aria-describedby="err-masterclass_session_id"' : '' ?>>
                            <legend>Choose a masterclass<span class="ja-req">*</span></legend>
                            <div class="ja-session-groups" id="sessionGroups">
                                <?php if (!$allSessions): ?>
                                    <p class="ja-sessions__empty">No upcoming masterclasses are scheduled right now. Please check back soon.</p>
                                <?php endif; ?>
                                <?php foreach ($groups as $group): ?>
                                    <?php if (!$group['sessions']) { continue; } ?>
                                    <div class="ja-session-group" data-country="<?= e($group['key']) ?>"<?= $group['key'] !== $selectedCountry ? ' hidden' : '' ?>>
                                        <p class="ja-mc-sessions__note"><?= e($sessionNotes[$group['key']] ?? 'Select one upcoming session.') ?></p>
                                        <?php foreach ($group['sessions'] as $s): ?>
                                            <?php $checked = $selectedSession && $selectedSession['id'] === $s['id']; ?>
                                            <label class="ja-session-row" for="ms-<?= (int) $s['id'] ?>" title="<?= e($s['title']) ?>">
                                                <input type="radio" id="ms-<?= (int) $s['id'] ?>" name="masterclass_session_id" value="<?= (int) $s['id'] ?>"
                                                       data-country="<?= e($group['key']) ?>"
                                                       data-utc="<?= e($s['starts_at_utc'] ?? '') ?>"
                                                       data-display="<?= e($s['display']) ?>"
                                                       data-date="<?= e($s['display_date_long']) ?>"
                                                       data-time="<?= e($s['display_time']) ?>"
                                                       data-title="<?= e($s['title']) ?>"
                                                       data-region="<?= e($s['region']) ?>"
                                                       <?= $checked ? 'checked' : '' ?> required>
                                                <span class="ja-session-radio" aria-hidden="true"></span>
                                                <span class="ja-session-row__date"><?= e($s['display_date_long']) ?></span>
                                                <span class="ja-session-row__time"><?= e($s['display_time']) ?></span>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <p class="ja-error" id="err-masterclass_session_id" data-error-for="masterclass_session_id"<?= isset($errors['masterclass_session_id']) ? '' : ' hidden' ?>><?= e($errors['masterclass_session_id'] ?? '') ?></p>
                        </fieldset>
                    </div>

                    <div class="ja-mc-actions">
                        <button type="submit" class="ja-btn-submit">
                            Submit application <span class="ja-btn-submit__arrow" aria-hidden="true">→</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script type="application/json" id="ja-states"><?= json_encode($statesByCountry, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
    <script type="application/json" id="ja-session-notes"><?= json_encode($sessionNotes, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
</main>
<?php require BASE_PATH . '/includes/footer.php'; ?>
